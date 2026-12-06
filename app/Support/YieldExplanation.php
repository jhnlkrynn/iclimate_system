<?php

namespace App\Support;

use App\Models\YieldPrediction;
use App\Models\YieldPredictionRequest;
use Carbon\CarbonInterface;

/**
 * Formats SHAP-based weather reasons and verdict summaries consistently across
 * Blade views, Reverb realtime events, and JSON status endpoints.
 */
final class YieldExplanation
{
    /** Only weather features may ever appear as reasons (season and month are always skipped). */
    public const ALLOWED_FEATURES = ['rainfall', 'tmax', 'tmin', 'rh'];

    public const MIN_CONTRIBUTION = 0.05;

    public static function verdict(?float $perHa, ?float $usualHa): string
    {
        if ($perHa === null || $usualHa === null || $usualHa <= 0) {
            return 'normal';
        }

        $diffPct = (($perHa - $usualHa) / $usualHa) * 100.0;

        return match (true) {
            $diffPct < -10.0 => 'lower',
            $diffPct > 10.0 => 'higher',
            default => 'normal',
        };
    }

    /**
     * Select up to 2 weather features pushing the estimate in the verdict's direction.
     *
     * @param  array<int, array<string, mixed>>|null  $reasons
     * @param  array<string, array<string, mixed>>|null  $shapContributions
     * @return list<array<string, mixed>>
     */
    public static function selectReasons(?array $reasons, ?array $shapContributions, string $verdict): array
    {
        if ($verdict === 'normal') {
            return [];
        }

        $targetSign = $verdict === 'lower' ? -1.0 : 1.0;
        $candidates = [];

        if (is_array($shapContributions) && $shapContributions !== []) {
            foreach ($shapContributions as $key => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $feature = strtolower((string) ($item['feature'] ?? $key));
                if (! in_array($feature, self::ALLOWED_FEATURES, true)) {
                    continue;
                }
                $shap = isset($item['shap']) && is_numeric($item['shap']) ? (float) $item['shap'] : 0.0;
                if ($shap * $targetSign > self::MIN_CONTRIBUTION) {
                    $candidates[] = ['feature' => $feature] + $item;
                }
            }
        } elseif (is_array($reasons)) {
            foreach ($reasons as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $feature = strtolower((string) ($item['feature'] ?? ''));
                if (! in_array($feature, self::ALLOWED_FEATURES, true)) {
                    continue;
                }
                $shap = isset($item['shap']) && is_numeric($item['shap']) ? (float) $item['shap'] : 0.0;
                if ($shap * $targetSign > self::MIN_CONTRIBUTION) {
                    $candidates[] = ['feature' => $feature] + $item;
                }
            }
        }

        usort($candidates, static fn (array $a, array $b): int => abs((float) ($b['shap'] ?? 0)) <=> abs((float) ($a['shap'] ?? 0)));

        return array_slice($candidates, 0, 2);
    }

    /**
     * Build display-ready reason items (max 2, or 1 close-to-usual fallback when verdict is lower/higher).
     *
     * @param  array<int, array<string, mixed>>|null  $reasons
     * @param  array<string, array<string, mixed>>|null  $shapContributions
     * @return list<array{feature: string, direction: string, icon: string, text: string}>
     */
    public static function displayReasons(?array $reasons, ?array $shapContributions, string $verdict): array
    {
        if ($verdict === 'normal') {
            return [];
        }

        $selected = self::selectReasons($reasons, $shapContributions, $verdict);
        if ($selected === []) {
            return [[
                'feature' => 'weather',
                'direction' => $verdict,
                'icon' => 'weather',
                'text' => __('yield_request.why_close_to_usual'),
            ]];
        }

        return array_map(fn (array $item): array => self::formatReason($item), $selected);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{feature: string, direction: string, icon: string, text: string}
     */
    public static function formatReason(array $item): array
    {
        $feature = strtolower((string) ($item['feature'] ?? 'weather'));
        $diff = isset($item['diff']) && is_numeric($item['diff']) ? (float) $item['diff'] : null;
        $direction = (string) ($item['direction'] ?? ($diff !== null && $diff < 0 ? 'lower' : 'higher'));
        $direction = $direction === 'lower' ? 'lower' : 'higher';

        $delta = self::formatDelta($feature, $diff);
        $key = "yield_request.why_{$feature}_{$direction}";
        $text = __($key, ['delta' => $delta]);

        if ($delta === '' && str_contains($text, ' ()')) {
            $text = str_replace(' ()', '', $text);
        }

        $icon = match ($feature) {
            'tmax', 'tmin' => 'heat',
            'rainfall' => 'rain',
            'rh' => 'humidity',
            default => 'weather',
        };

        return [
            'feature' => $feature,
            'direction' => $direction,
            'icon' => $icon,
            'text' => $text,
        ];
    }

    private static function formatDelta(string $feature, ?float $diff): string
    {
        if ($diff === null) {
            return '';
        }

        $sign = $diff >= 0 ? '+' : '−';
        $abs = abs($diff);

        return match ($feature) {
            'tmax', 'tmin' => $sign.number_format($abs, 1).'°C',
            'rainfall' => $sign.number_format((int) round($abs)).' mm',
            'rh' => $sign.number_format((int) round($abs)).'%',
            default => '',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function payloadForRequest(YieldPredictionRequest $request): array
    {
        $perHa = $request->predicted_yield !== null ? (float) $request->predicted_yield : null;
        $usualHa = $request->historical_average !== null ? (float) $request->historical_average : null;
        $verdict = self::verdict($perHa, $usualHa);
        $details = is_array($request->details) ? $request->details : [];

        [$low, $high] = $perHa !== null
            ? YieldRangeFormatter::bounds($perHa, $details['low'] ?? null, $details['high'] ?? null)
            : [null, null];

        $rawReasons = is_array($details['reasons'] ?? null) ? $details['reasons'] : [];
        $shapContributions = is_array($details['shap_contributions'] ?? null) ? $details['shap_contributions'] : null;
        $selectedReasons = self::selectReasons($rawReasons, $shapContributions, $verdict);

        $timestamp = $request->completed_at ?? $request->updated_at;

        if ($request->isBaseline()) {
            // The labelled average of past seasons: no verdict, no weather reasons (it is not a forecast).
            $baseline = is_array($details['baseline'] ?? null) ? $details['baseline'] : [];

            return [
                'method' => 'baseline',
                'predicted_yield' => $perHa !== null ? round($perHa, 2) : null,
                'predicted_yield_low' => $details['low'] ?? null,
                'predicted_yield_high' => $details['high'] ?? null,
                'total_tons' => $request->total_tons !== null ? round((float) $request->total_tons, 2) : null,
                'historical_average' => null,
                'area_hectares' => $request->area_hectares !== null ? round((float) $request->area_hectares, 2) : null,
                'season' => $request->season,
                'label' => YieldBaselineDisplay::label($baseline),
                'provenance' => YieldBaselineDisplay::provenance($baseline),
                'updated_at' => $timestamp?->toIso8601String(),
                'updated_at_human' => self::formatTimestamp($timestamp),
            ];
        }

        return [
            'method' => 'model',
            'predicted_yield' => $perHa !== null ? round($perHa, 2) : null,
            'predicted_yield_low' => $low,
            'predicted_yield_high' => $high,
            'total_tons' => $request->total_tons !== null ? round((float) $request->total_tons, 2) : null,
            'historical_average' => $usualHa !== null ? round($usualHa, 2) : null,
            'area_hectares' => $request->area_hectares !== null ? round((float) $request->area_hectares, 2) : null,
            'season' => $request->season,
            'verdict' => $verdict,
            'reasons' => $selectedReasons,
            'display_reasons' => self::displayReasons($rawReasons, $shapContributions, $verdict),
            'updated_at' => $timestamp?->toIso8601String(),
            'updated_at_human' => self::formatTimestamp($timestamp),
        ];
    }

    /**
     * @param  array<string, mixed>  $estimate
     * @return array<string, mixed>
     */
    public static function payloadForPrediction(YieldPrediction $prediction, array $estimate = []): array
    {
        $perHa = $prediction->predicted_yield !== null ? (float) $prediction->predicted_yield : null;
        $usualHa = isset($estimate['usual']) && is_numeric($estimate['usual']) ? (float) $estimate['usual'] : null;
        $verdict = self::verdict($perHa, $usualHa);

        [$low, $high] = $perHa !== null
            ? YieldRangeFormatter::bounds(
                $perHa,
                $estimate['predicted_yield_low'] ?? $estimate['low'] ?? null,
                $estimate['predicted_yield_high'] ?? $estimate['high'] ?? null,
            )
            : [null, null];

        $rawReasons = is_array($prediction->reasons) ? $prediction->reasons : (is_array($estimate['reasons'] ?? null) ? $estimate['reasons'] : []);
        $shapContributions = is_array($estimate['shap_contributions'] ?? null) ? $estimate['shap_contributions'] : null;
        $selectedReasons = self::selectReasons($rawReasons, $shapContributions, $verdict);

        $area = $prediction->area_hectares !== null ? (float) $prediction->area_hectares : null;
        $totalTons = $perHa !== null && $area !== null ? round($perHa * $area, 2) : null;
        $timestamp = $prediction->generated_at ?? $prediction->updated_at;

        return [
            'farm_id' => $prediction->farm_id,
            'predicted_yield' => $perHa !== null ? round($perHa, 2) : null,
            'predicted_yield_low' => $low,
            'predicted_yield_high' => $high,
            'total_tons' => $totalTons,
            'historical_average' => $usualHa !== null ? round($usualHa, 2) : null,
            'area_hectares' => $area !== null ? round($area, 2) : null,
            'season' => $prediction->season,
            'verdict' => $verdict,
            'reasons' => $selectedReasons,
            'display_reasons' => self::displayReasons($rawReasons, $shapContributions, $verdict),
            'updated_at' => $timestamp?->toIso8601String(),
            'updated_at_human' => self::formatTimestamp($timestamp),
        ];
    }

    public static function formatTimestamp(?CarbonInterface $timestamp): ?string
    {
        return $timestamp?->timezone(BusinessClock::timezone())->format('M j, g:i A');
    }
}
