<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sample cases for a presentation (ICLIMATE_SAMPLE_CASES=true), read only by the Heat Map's Cases layer and Records of
 * Losses, which both say "Includes sample data" while they are on. They are worked out here and never saved: a saved
 * harvest would also reach the yield estimates, the averages and the training export.
 */
final class SampleCases
{
    /** barangay => [harvests this season, harvests last season, typhoon help this season, typhoon help last season] */
    private const COUNTS = [
        'Bagong Pook' => [1, 1, 0, 0],
        'Balibago' => [5, 0, 1, 1],
        'Barangay 1 (Pob.)' => [3, 0, 0, 0],
        'Barangay 2 (Pob.)' => [1, 2, 0, 0],
        'Barangay 3 (Pob.)' => [2, 1, 0, 0],
        'Barangay 4 (Pob.)' => [2, 1, 0, 0],
        'Barangay 5 (Pob.)' => [1, 1, 0, 0],
        'Binubusan' => [4, 1, 0, 1],
        'Bungahan' => [3, 1, 0, 0],
        'Cumba' => [2, 3, 0, 0],
        'Humayingan' => [1, 2, 0, 0],
        'Kapito' => [2, 2, 0, 0],
        'Lumaniag' => [3, 2, 1, 1],
        'Luyahan' => [2, 1, 0, 0],
        'Malaruhatan' => [10, 3, 0, 0],
        'Matabungkay' => [5, 1, 1, 2],
        'Prenza' => [3, 1, 0, 0],
        'Puting-Kahoy' => [1, 2, 0, 0],
        'San Diego' => [2, 1, 0, 1],
    ];

    private function __construct() {}

    public static function enabled(): bool
    {
        return (bool) config('iclimate.sample_cases', false);
    }

    /** @return Collection<int, array{farmer: string, barangay: string, date: CarbonImmutable, expected: float, actual: float, area: float}> */
    public static function harvests(): Collection
    {
        return self::spread(0)->map(function (array $case): array {
            $i = $case['n'];
            $expected = round(3.6 + ($i * 7 % 9) / 10, 2);

            return $case + ['expected' => $expected, 'actual' => round($expected - 0.08 - ($i * 5 % 11) / 20, 2), 'area' => round(0.5 + ($i * 3 % 8) / 4, 2)];
        });
    }

    /** @return Collection<int, array{farmer: string, barangay: string, date: CarbonImmutable}> */
    public static function helpAnswers(): Collection
    {
        return self::spread(2);
    }

    /** The cases of COUNTS from column $column (this season) and the next one (last season), spread over each season. */
    private static function spread(int $column): Collection
    {
        if (! self::enabled()) {
            return collect();
        }
        $today = CarbonImmutable::now('Asia/Manila')->startOfDay();
        $current = RiceSeason::window($today);
        $previous = RiceSeason::window($current['start']->subDay());
        $names = User::query()->where('role', User::ROLE_FARMER)->where('email', 'like', '%@'.RecordProvenance::DEMO_EMAIL_DOMAIN)->orderBy('id')->get(['name', 'barangay']);
        $cases = [];
        $n = 0;
        foreach (self::COUNTS as $barangay => $counts) {
            $local = $names->filter(fn (User $user): bool => LianBarangays::canonicalName($user->barangay) === $barangay)->values();
            $pool = $local->isEmpty() ? $names : $local;
            foreach ([[$current['start'], $today], [$previous['start']->addMonths(3), $previous['end']->startOfDay()]] as $s => [$from, $to]) {
                $days = max(1, (int) $from->startOfDay()->diffInDays($to));
                for ($k = 0; $k < $counts[$column + $s]; $k++) {
                    $n++;
                    $cases[] = [
                        'n' => $n,
                        'farmer' => $pool->isEmpty() ? 'Sample farmer '.$n : (string) $pool[($n + $k) % $pool->count()]->name,
                        'barangay' => $barangay,
                        'date' => $from->startOfDay()->addDays($n * 13 % ($days + 1)),
                    ];
                }
            }
        }

        return collect($cases);
    }
}
