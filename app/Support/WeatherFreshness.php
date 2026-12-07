<?php

namespace App\Support;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * TC-WTH-007: one rule for "this weather data is out of date", shared by the farmer dashboard and the Heat Map
 * (components/stale-weather): older than the refresh window farmer_dashboard.weather.stale_after_minutes.
 * An unknown time is never called stale (the page then shows no "Updated" time either).
 */
final class WeatherFreshness
{
    public static function windowMinutes(): int
    {
        return max(1, (int) config('farmer_dashboard.weather.stale_after_minutes', 60));
    }

    public static function isStale(DateTimeInterface|string|null $at, ?CarbonInterface $now = null): bool
    {
        if ($at === null || $at === '') {
            return false;
        }
        $time = $at instanceof DateTimeInterface ? Carbon::instance($at) : rescue(fn () => Carbon::parse($at), null, false);
        if ($time === null) {
            return false;
        }

        return $time->diffInMinutes($now ?? now(), true) > self::windowMinutes() && $time->lessThan($now ?? now());
    }
}
