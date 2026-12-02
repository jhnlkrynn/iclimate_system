<?php

namespace App\Support;

final class YieldRangeFormatter
{
    /**
     * @return array{0: float, 1: float}
     */
    public static function bounds(float $predictedYield, mixed $low = null, mixed $high = null): array
    {
        $q10 = (float) config('prediction.rice_yield.interval_80.q10', -0.8889);
        $q90 = (float) config('prediction.rice_yield.interval_80.q90', 0.3891);

        $resolvedLow = is_numeric($low) ? max(0.0, (float) $low) : max(0.0, $predictedYield + $q10);
        $resolvedHigh = is_numeric($high) ? max($resolvedLow, (float) $high) : max($resolvedLow, $predictedYield + $q90);

        return [round($resolvedLow, 2), round($resolvedHigh, 2)];
    }

    /** "4.50 t/ha (80% range 3.61–4.89)": the estimate with its range (owner decision 2026-12-02: never "preliminary"). */
    public static function format(float $predictedYield, mixed $low = null, mixed $high = null, ?string $locale = null): string
    {
        return number_format($predictedYield, 2).' t/ha ('.self::range($predictedYield, $low, $high, $locale).')';
    }

    /** "80% range 3.61–4.89" ("80% saklaw …" in Filipino). */
    public static function range(float $predictedYield, mixed $low = null, mixed $high = null, ?string $locale = null): string
    {
        [$resolvedLow, $resolvedHigh] = self::bounds($predictedYield, $low, $high);

        return __('farmer.predictions.range_80', [], $locale ?? app()->getLocale()).' '.number_format($resolvedLow, 2).'–'.number_format($resolvedHigh, 2);
    }
}
