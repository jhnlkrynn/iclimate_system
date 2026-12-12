<?php

namespace App\Services\AI;

use App\Models\HeatmapArea;

/**
 * The one response contract for Climora's barangay climate-risk answers, shared
 * by AIOrchestratorService and RoleAssistantService so both paths classify a
 * rating the same way and say "no rating" with the same words in both languages.
 *
 *  - current: a calculated (non-placeholder) row computed within
 *    HeatmapArea::CURRENT_WINDOW_HOURS, and the live risk map does not report
 *    the barangay as No Data.
 *  - stale:   a calculated row exists but fails either condition above.
 *  - no_data: no calculated row at all. Placeholders never count, and no
 *    Low/Moderate/High level is ever invented for this status.
 */
final class ClimateRiskReplies
{
    public const CURRENT = 'current';

    public const STALE = 'stale';

    public const NO_DATA = 'no_data';

    /**
     * @param  HeatmapArea|null  $row  a row from HeatmapArea::computed() only
     * @param  array<string, mixed>|null  $liveDetail  BarangayRiskMapService::detailFor(), null when unavailable
     */
    public static function status(?HeatmapArea $row, ?array $liveDetail): string
    {
        return match (true) {
            $row === null => self::NO_DATA,
            ($liveDetail['risk_level'] ?? null) === 'No Data' => self::NO_DATA,
            $row->isCurrentlyComputed() => self::CURRENT,
            default => self::STALE,
        };
    }

    /**
     * 2026-12-12 (one rating everywhere): the barangay's weekly rating exactly as the Heat Map and the farmer Barangay
     * Risk card show it (BarangayWeekRiskService), in the assistant's words. null when there is no rating.
     *
     * @return array{risk_level: string, risk_type: string, risk_computed_at: \DateTimeInterface}|null
     */
    public static function weekly(?string $barangay): ?array
    {
        if (! $barangay) {
            return null;
        }
        $week = rescue(fn () => app(\App\Services\Risk\BarangayWeekRiskService::class)->forBarangay($barangay, 'week'), null, false);
        if (! is_array($week) || ! in_array($week['level'] ?? null, ['low', 'moderate', 'high', 'severe'], true)) {
            return null;
        }

        return [
            'risk_level' => ucfirst((string) $week['level']),
            'risk_type' => match ($week['reason'] ?? null) {
                'heavy_rain' => 'heavy rain and flooding',
                'strong_wind' => 'strong wind',
                'heat' => 'heat',
                'dry' => 'dry weather (drought)',
                'typhoon' => 'typhoon',
                default => 'general conditions',
            },
            'risk_computed_at' => $week['updated_at'] ?? now(),
        ];
    }

    /**
     * The stored HeatmapArea row (kept for its planting and irrigation text) with its rating replaced by the weekly
     * rating, so the assistant never says "Moderate risk for Typhoon" while the Heat Map shows Low. Not saved.
     */
    public static function withWeeklyRating(?HeatmapArea $row, ?string $barangay): ?HeatmapArea
    {
        $weekly = self::weekly($barangay ?? $row?->barangay);
        if ($weekly === null) {
            return $row;
        }
        $row = $row ? clone $row : new HeatmapArea(['barangay' => \App\Support\LianBarangays::canonicalName($barangay) ?? $barangay]);
        $row->risk_level = $weekly['risk_level'];
        $row->risk_type = $weekly['risk_type'];
        $row->risk_computed_at = $weekly['risk_computed_at'];

        return $row;
    }

    /** The no_data answer for one barangay, or for all of Lian when no barangay is in question. */
    public static function noData(string $language, bool $forBarangay = true): string
    {
        $tagalog = str_contains($language, 'Tagalog');

        if ($forBarangay) {
            return $tagalog
                ? 'Wala pang available na farm-risk rating para sa barangay na ito. Bantayan muna ang latest weather at advisories.'
                : 'No calculated farm-risk rating is available for this barangay yet. Check the latest weather and advisories.';
        }

        return $tagalog
            ? 'Wala pang available na farm-risk rating para sa mga barangay ngayon. Bantayan muna ang latest weather at advisories.'
            : 'No calculated farm-risk rating is available for any barangay right now. Check the latest weather and advisories.';
    }
}
