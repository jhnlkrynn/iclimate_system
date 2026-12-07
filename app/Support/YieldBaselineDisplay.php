<?php

namespace App\Support;

use App\Services\Prediction\YieldBaselineEstimate;

/**
 * The words shown with a baseline estimate (YieldBaselineEstimate), the same on every page, the heat map and
 * Climora: its label ("Based on the average of past N wet seasons, not a model prediction.") and its source lines
 * (method, seasons used, data dates, range, farm-type adjustment and source, held-out MAE / RMSE).
 * TC-USB-003 (2026-12-07): Rice Farmers get the held-out check in plain words ("usually off by about 0.52 t/ha");
 * MAO Staff keep MAE / RMSE.
 */
final class YieldBaselineDisplay
{
    /** @param  array<string, mixed>  $baseline */
    public static function label(array $baseline, ?string $locale = null): string
    {
        return YieldBaselineEstimate::label((int) ($baseline['season_count'] ?? 0), (string) ($baseline['season'] ?? RiceSeason::WET), $locale);
    }

    /**
     * @param  array<string, mixed>  $baseline
     * @return array<string, string> keyed lines: method, level, seasons, data, range, farm_type, held_out
     */
    public static function provenance(array $baseline, ?string $locale = null, ?bool $plain = null): array
    {
        $plain ??= auth()->user()?->role === \App\Models\User::ROLE_FARMER;
        $t = fn (string $key, array $r = []): string => __('yield_request.baseline.'.$key, $r, $locale);
        $n = fn ($v): string => number_format((float) $v, 2);
        $seasons = array_map(fn (array $s): string => $s['label'].' '.$n($s['t_ha']), (array) ($baseline['seasons_used'] ?? []));
        $psa = (array) ($baseline['psa'] ?? []);
        $held = (array) ($baseline['held_out'] ?? []);

        $lines = [
            'method' => $t('method'),
            'level' => ($baseline['level'] ?? null) === YieldBaselineEstimate::LEVEL_BARANGAY
                ? $t('level_barangay', ['barangay' => (string) ($baseline['barangay'] ?? '')])
                : $t('level_lian'),
            'seasons' => $t('seasons_used', ['list' => implode(', ', $seasons)]),
            'data' => $t('data_dates', [
                'from' => (string) ($baseline['data_from'] ?? '—'),
                'to' => (string) ($baseline['data_to'] ?? '—'),
                'sources' => implode('; ', (array) ($baseline['sources'] ?? [])),
            ]),
            'range' => $t('range', ['low' => $n($baseline['low'] ?? 0), 'high' => $n($baseline['high'] ?? 0)]),
        ];
        if (! empty($baseline['farm_type']) && ($psa['seasons'] ?? 0) > 0) {
            $lines['farm_type'] = $t('farm_type', [
                'type' => (string) $baseline['farm_type'],
                'factor' => number_format((float) ($baseline['farm_type_factor'] ?? 1), 2),
                'irrigated' => $n($psa['irrigated'] ?? 0),
                'rainfed' => $n($psa['rainfed'] ?? 0),
                'source' => (string) ($psa['source'] ?? ''),
            ]);
        } elseif (! empty($baseline['farm_type'])) {
            $lines['farm_type'] = $t('farm_type_none');
        }
        if ($plain && is_numeric($held['mae'] ?? null)) {
            $lines['held_out'] = $t('held_out_plain', [
                'count' => (int) ($held['count'] ?? 0),
                'from' => (string) ($held['from'] ?? '—'),
                'to' => (string) ($held['to'] ?? '—'),
                'mae' => $n($held['mae']),
            ]);
        } elseif (is_numeric($held['mae'] ?? null) && is_numeric($held['rmse'] ?? null)) {
            $lines['held_out'] = $t('held_out', [
                'count' => (int) ($held['count'] ?? 0),
                'from' => (string) ($held['from'] ?? '—'),
                'to' => (string) ($held['to'] ?? '—'),
                'mae' => $n($held['mae']),
                'rmse' => $n($held['rmse']),
            ]);
        }

        return $lines;
    }
}
