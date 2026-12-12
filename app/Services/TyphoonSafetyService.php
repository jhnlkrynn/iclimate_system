<?php

namespace App\Services;

use App\Models\PlantingAdvisory;
use App\Services\Risk\BarangayWeekRiskService;
use App\Services\Weather\LianBarangayWeatherService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The open typhoon event that asks farmers for a Safety Check-In (and makes the Heat Map Severe).
 *
 * 2026-12-12 reliability fix: a free-text advisory that only *mentions* a storm no longer opens an event. Only two
 * trusted sources can:
 *   1. an official PAGASA tropical-cyclone bulletin (not the weekly outlook), or
 *   2. an MAO alert sent with the type "Typhoon".
 * An MAO alert is also checked against the barangay forecast: when no barangay expects strong wind or heavy rain today
 * or tomorrow, farmers don't see it and the MAO is asked to review it instead (unconfirmedEvent()). A PAGASA bulletin
 * is official and skips that check. When there is no forecast at all the alert is trusted, so a real typhoon is never
 * hidden by a failed weather refresh.
 */
class TyphoonSafetyService
{
    /**
     * A typhoon advisory with no end date (older MAO alerts were saved without one) only counts as an open event for this
     * long after it was posted, so a past or test "Typhoon Warning" can't keep the farmer check-in on screen forever.
     */
    public const OPEN_ENDED_HOURS = 72;

    /** PAGASA bulletin titles that name a tropical cyclone (used for bulletins saved before bulletin_type existed). */
    private const CYCLONE_TITLE = '/\b(typhoon|tropical\s+cyclone|tropical\s+storm|tropical\s+depression|super\s+typhoon|tcws|tropical\s+cyclone\s+wind\s+signal)\b/i';

    /** @var array{event: array<string, mixed>, confirmed: bool}|false|null short memo (several callers per page); false = nothing found */
    private array|false|null $found = null;

    private ?int $foundAt = null;

    /** The event farmers see: from a trusted source and, for an MAO alert, backed by the forecast. */
    public function activeEvent(): ?array
    {
        $found = $this->find();

        return $found && $found['confirmed'] ? $found['event'] : null;
    }

    /** For the MAO only: a typhoon alert in effect that the forecast does not back up, so farmers don't see it. */
    public function unconfirmedEvent(): ?array
    {
        $found = $this->find();

        return $found && ! $found['confirmed'] ? $found['event'] : null;
    }

    /** @return array{event: array<string, mixed>, confirmed: bool}|false */
    private function find(): array|false
    {
        // A few seconds only: long-running workers keep this object, and an alert can end at any time.
        if ($this->found !== null && $this->foundAt !== null && time() - $this->foundAt < 30) {
            return $this->found;
        }
        $this->foundAt = time();

        $cutoff = now()->subHours(self::OPEN_ENDED_HOURS);
        $trusted = PlantingAdvisory::query()
            ->active()
            ->where(function ($query) use ($cutoff) {
                $query->whereNotNull('valid_until')
                    ->orWhere('published_at', '>=', $cutoff)
                    ->orWhere(fn ($q) => $q->whereNull('published_at')->where('created_at', '>=', $cutoff));
            })
            ->latest('valid_from')
            ->latest()
            ->take(50)
            ->get()
            ->filter(fn (PlantingAdvisory $advisory): bool => $this->trustedKind($advisory) !== null)
            ->values();

        if ($trusted->isEmpty()) {
            return $this->found = false;
        }

        // An official PAGASA cyclone bulletin is enough on its own.
        $pagasa = $trusted->first(fn (PlantingAdvisory $a): bool => $this->trustedKind($a) === 'pagasa');
        if ($pagasa) {
            return $this->found = ['event' => $this->event($pagasa, 'pagasa', true), 'confirmed' => true];
        }

        $alert = $trusted->first();
        $confirmed = $this->forecastShowsStorm() !== false;

        return $this->found = ['event' => $this->event($alert, 'mao', $confirmed), 'confirmed' => $confirmed];
    }

    /** 'pagasa', 'mao', or null when this advisory may not open a typhoon event. */
    public function trustedKind(PlantingAdvisory $advisory): ?string
    {
        $meta = is_array($advisory->metadata) ? $advisory->metadata : [];

        if ($advisory->source === 'MAO Alert') {
            return ($meta['alert_type'] ?? null) === 'typhoon' ? 'mao' : null;
        }

        if (in_array($advisory->source, [PlantingAdvisory::SOURCE_PAGASA_LEGACY, PlantingAdvisory::SOURCE_PAGASA_ONLINE_ADVISORY], true)) {
            if (isset($meta['bulletin_type'])) {
                return $meta['bulletin_type'] === 'cyclone' ? 'pagasa' : null;
            }

            return preg_match(self::CYCLONE_TITLE, (string) $advisory->title) === 1 ? 'pagasa' : null;
        }

        return null;
    }

    /**
     * Does any barangay expect heavy rain or strong wind today or tomorrow (Philippine dates)? Uses the Heat Map's own
     * limits. null when no forecast for those days is saved.
     */
    public function forecastShowsStorm(): ?bool
    {
        $records = rescue(fn (): array => app(LianBarangayWeatherService::class)->savedForecasts(), [], false);
        $today = CarbonImmutable::now(BarangayWeekRiskService::TIMEZONE);
        $dates = [$today->toDateString(), $today->addDay()->toDateString()];
        $seen = false;

        foreach ($records as $record) {
            if (\App\Services\Analytics\FarmerDashboardService::forecastTooOld($record['fetched_at'] ?? null)) {
                continue;   // an old forecast neither confirms nor rejects a typhoon
            }
            foreach ((array) ($record['daily'] ?? []) as $day) {
                if (! is_array($day) || ! in_array(substr((string) ($day['date'] ?? ''), 0, 10), $dates, true)) {
                    continue;
                }
                $rain = is_numeric($day['rainfall'] ?? null) ? (float) $day['rainfall'] : null;
                $wind = is_numeric($day['wind_speed_max'] ?? null) ? (float) $day['wind_speed_max'] : null;
                if ($rain === null && $wind === null) {
                    continue;
                }
                $seen = true;
                if (($rain !== null && $rain >= BarangayWeekRiskService::HEAVY_RAIN_MM)
                    || ($wind !== null && $wind >= BarangayWeekRiskService::STRONG_WIND_KMH)) {
                    return true;
                }
            }
        }

        return $seen ? false : null;
    }

    /** Typhoon MAO alerts in effect now (any forecast), newest first, for the MAO's own status panel. */
    public function activeMaoAlerts(): Collection
    {
        return PlantingAdvisory::query()->active()->where('source', 'MAO Alert')->latest('id')->take(50)->get()
            ->filter(fn (PlantingAdvisory $a): bool => $this->trustedKind($a) === 'mao')
            ->values();
    }

    private function event(PlantingAdvisory $advisory, string $kind, bool $confirmed): array
    {
        return [
            'key' => 'advisory-'.$advisory->id,
            'id' => $advisory->id,
            'kind' => $kind,
            'title' => $advisory->title,
            'source' => $advisory->source ?: 'iClimate advisory',
            'severity' => $advisory->severityLabel(),
            'valid_until' => $advisory->valid_until,
            'forecast_confirmed' => $confirmed,
            'batch' => is_array($advisory->metadata) ? ($advisory->metadata['alert_batch'] ?? null) : null,
            'reason' => Str::limit($advisory->summary ?: $advisory->message ?: $advisory->content, 160),
        ];
    }
}
