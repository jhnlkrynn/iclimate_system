<?php

namespace App\Services\Reports;

use App\Models\FarmerPlantingSchedule;
use App\Models\User;
use App\Support\LianBarangays;
use App\Support\MaoScope;
use App\Support\RecordProvenance;
use App\Support\RiceSeason;
use App\Support\SampleCases;
use App\Support\SchemaCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Reports > Records of Losses: every recorded harvest whose actual yield is below its expected (predicted) yield, both
 * above 0. Loss in t/ha = expected - actual; tons lost = loss x farm area, only when the area is on file. No cause is
 * given: the harvest record has no field for one. Demo-seeder harvests are listed too, and marked as demo records.
 */
final class HarvestLosses
{
    public const NO_DATE = 'none';

    /** @return Builder<FarmerPlantingSchedule> the harvests below expected yield (also the Heat Map's harvest cases) */
    public static function query(): Builder
    {
        return FarmerPlantingSchedule::query()
            ->where('actual_yield', '>', 0)->where('predicted_yield', '>', 0)
            ->whereColumn('actual_yield', '<', 'predicted_yield');
    }

    /** The same harvest entered twice has the same key, so it is listed and counted once. */
    public static function duplicateKey(FarmerPlantingSchedule $plan): string
    {
        return $plan->farm_id === null ? 'plan:'.$plan->id : implode('|', [
            $plan->user_id, $plan->farm_id, $plan->planting_date?->toDateString(), $plan->harvested_on?->toDateString(),
            $plan->rice_variety_id, $plan->farm_area_hectares,
        ]);
    }

    /**
     * @return array{rows: Collection<int, array<string, mixed>>, totals: array<string, mixed>, seasons: array<string, string>,
     *     barangays: list<string>, season: ?string, barangay: ?string, recorded: int}
     */
    public function build(?User $viewer, mixed $season = null, mixed $barangay = null): array
    {
        $all = $this->records($viewer);
        // Newest season first; harvests without a date last.
        $seasons = $all->sortByDesc(fn (array $row): string => $row['date'] ?? '')->pluck('season', 'season_key')->all();
        $barangays = $all->pluck('barangay')->filter()->unique()->sort()->values()->all();
        $season = is_string($season) && isset($seasons[$season]) ? $season : null;
        $barangay = is_string($barangay) && in_array($barangay, $barangays, true) ? $barangay : null;

        $rows = $all->when($season !== null, fn (Collection $set) => $set->where('season_key', $season))
            ->when($barangay !== null, fn (Collection $set) => $set->where('barangay', $barangay))->values();
        $withArea = $rows->whereNotNull('tons');

        return [
            'rows' => $rows,
            'totals' => [
                'harvests' => $rows->count(),
                'farmers' => $rows->pluck('farmer_id')->unique()->count(),
                'loss' => $rows->isEmpty() ? null : (float) $rows->avg('loss'),
                'tons' => $withArea->isEmpty() ? null : (float) $withArea->sum('tons'),
                'without_area' => $rows->count() - $withArea->count(),
                'demo' => $rows->where('demo', true)->count(),
            ],
            'seasons' => $seasons,
            'barangays' => $barangays,
            'season' => $season,
            'barangay' => $barangay,
            'recorded' => $all->count(),
        ];
    }

    /** @return Collection<int, array<string, mixed>> newest harvest first, only the barangays the MAO user is viewing */
    private function records(?User $viewer): Collection
    {
        if (! SchemaCache::hasColumn('farmer_planting_schedules', 'actual_yield') || ! SchemaCache::hasColumn('farmer_planting_schedules', 'predicted_yield')) {
            return collect();
        }
        $scope = MaoScope::barangays($viewer);

        return $this->rows(self::query())->concat($this->sampleRows())->sortByDesc(fn (array $row): string => $row['date'] ?? '')
            ->when($scope !== null, fn (Collection $rows) => $rows->whereIn('barangay', $scope))->values();
    }

    /** Presentation losses (SampleCases), the same ones the Heat Map counts: nothing unless they are switched on. */
    private function sampleRows(): Collection
    {
        return SampleCases::harvests()->map(function (array $case): array {
            [$key, $label] = $this->season($case['date']);
            $loss = round($case['expected'] - $case['actual'], 2);

            return [
                'farmer_id' => 'sample:'.$case['farmer'], 'farmer' => $case['farmer'], 'barangay' => $case['barangay'],
                'season_key' => $key, 'season' => $label, 'start_year' => (int) substr($key, -4), 'date' => $case['date']->toDateString(),
                'expected' => $case['expected'], 'actual' => $case['actual'], 'loss' => $loss, 'percent' => round($loss / $case['expected'] * 100, 1),
                'area' => $case['area'], 'tons' => round($loss * $case['area'], 2), 'demo' => true,
            ];
        });
    }

    /**
     * A farmer's own losses, never another farmer's (build() is the MAO's list).
     *
     * @return Collection<int, array<string, mixed>> newest harvest first
     */
    public function forFarmer(User $farmer): Collection
    {
        if (! SchemaCache::hasColumn('farmer_planting_schedules', 'actual_yield') || ! SchemaCache::hasColumn('farmer_planting_schedules', 'predicted_yield')) {
            return collect();
        }

        return $this->rows(self::query()->where('user_id', $farmer->id));
    }

    /** @return Collection<int, array<string, mixed>> newest harvest first */
    private function rows(Builder $query): Collection
    {
        return $query->with(['farmer.farmerProfile', 'farm:id,barangay'])->orderBy('id')->get()
            ->unique(fn (FarmerPlantingSchedule $plan): string => self::duplicateKey($plan))
            ->map(function (FarmerPlantingSchedule $plan): array {
                $expected = (float) $plan->predicted_yield;
                $actual = (float) $plan->actual_yield;
                $area = (float) $plan->farm_area_hectares;
                $loss = round($expected - $actual, 2);
                [$key, $label] = $this->season($plan->harvested_on);

                return [
                    'farmer_id' => $plan->user_id,
                    'farmer' => $plan->farmer?->farmerProfile?->full_name ?: $plan->farmer?->name ?: 'Unknown farmer',
                    'barangay' => LianBarangays::canonicalName($plan->barangay) ?? LianBarangays::canonicalName($plan->farm?->barangay) ?? ($plan->barangay ?: null),
                    'season_key' => $key,
                    'season' => $label,
                    'start_year' => $key === self::NO_DATE ? null : (int) substr($key, -4),
                    'date' => $plan->harvested_on?->toDateString(),
                    'expected' => $expected,
                    'actual' => $actual,
                    'loss' => $loss,
                    'percent' => round($loss / $expected * 100, 1),
                    'area' => $area > 0 ? $area : null,
                    'tons' => $area > 0 ? round($loss * $area, 2) : null,
                    'demo' => RecordProvenance::isDemoHarvest($plan),
                ];
            })->toBase()
            ->sortByDesc(fn (array $row): string => $row['date'] ?? '')->values();
    }

    /** @return array{0: string, 1: string} the rice season of the harvest date: ["Wet-2026", "Wet (May–Oct) 2026"] */
    private function season(?\DateTimeInterface $harvested): array
    {
        if ($harvested === null) {
            return [self::NO_DATE, 'No harvest date'];
        }
        $window = RiceSeason::window(CarbonImmutable::instance($harvested));

        return [$window['season'].'-'.$window['start']->year, RiceSeason::label($window['season'], $window['start']->year, 'en')];
    }
}
