<?php

namespace App\Services\Farmer;

use App\Models\Farm;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Support\LocalDate;
use App\Support\RiceSeason;
use Carbon\CarbonImmutable;

/**
 * The farm's own stored yield estimate: the latest finished request of the Yield Prediction page (analysis.yield) for
 * one farm. One lookup for the farmer dashboard's "Expected yield" card (TC-FDB-009) and Climora's answer to "What is
 * my expected harvest?" (TC-AI-004), so they always name the same figure. Nothing is worked out here: a request that
 * did not finish, or a model estimate the accuracy gate does not show, is never returned.
 */
final class StoredFarmYieldEstimate
{
    /** @param  ?string  $season  Wet / Dry to only take an estimate for that season */
    public function latest(User $user, ?Farm $farm, ?string $season = null, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): ?YieldPredictionRequest
    {
        return YieldPredictionRequest::query()
            ->with('farm:id,farm_name,barangay')
            ->where('user_id', $user->getKey())
            ->where('scope', YieldPredictionRequest::SCOPE_FARM)
            ->where('status', YieldPredictionRequest::DONE)
            ->whereNotNull('predicted_yield')
            ->when($farm !== null, fn ($q) => $q->where('farm_id', $farm->getKey()))
            ->when($season !== null, fn ($q) => $q->where('season', $season))
            ->when($from !== null && $to !== null, fn ($q) => $q->whereBetween('target_month', [$from->toDateString(), $to->toDateString()]))
            ->orderByDesc('completed_at')->orderByDesc('id')
            ->limit(10)->get()
            ->first(fn (YieldPredictionRequest $r): bool => $r->showsResult());
    }

    /**
     * The farm's stored estimate for the rice season that contains $now (not a coming season's, and not one made for
     * another farm type than the farm has today). Farmer Home's "Expected yield" card, its expected harvest in tons, its
     * yield comparison and the Forecast page all name this one figure (2026-12-30: they showed 4.24 and 4.23).
     */
    public function forSeason(User $user, Farm $farm, CarbonImmutable $now): ?YieldPredictionRequest
    {
        $window = RiceSeason::window($now);
        $record = $this->latest($user, $farm, $window['season'], $window['start'], $window['end']);
        $type = fn (mixed $value): string => mb_strtolower(trim((string) $value));

        return $record !== null && $type($farm->farm_type) !== '' && $type($record->farm_type) !== $type($farm->farm_type) ? null : $record;
    }

    /** "Dry season · harvest Mar 2027" in the given language. */
    public static function seasonText(YieldPredictionRequest $record, string $locale): string
    {
        $season = __('yield_request.season_short_'.strtolower((string) $record->season), [], $locale);
        if ($record->target_month === null) {
            return $season;
        }

        return __('farmer.kpis.stored_yield.season', ['season' => $season, 'month' => LocalDate::format($record->target_month, 'M Y', $locale)], $locale);
    }
}
