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

    public static function format(float $predictedYield, mixed $low = null, mixed $high = null, bool $withPreliminary = true, ?string $locale = null): string
    {
        [$resolvedLow, $resolvedHigh] = self::bounds($predictedYield, $low, $high);
        $range = number_format($resolvedLow, 1).'–'.number_format($resolvedHigh, 1).' t/ha';

        if (! $withPreliminary) {
            return $range;
        }

        $loc = $locale ?? app()->getLocale();

        return $loc === 'fil'
            ? $range.' (paunang tantiya)'
            : $range.' (preliminary)';
    }
}
