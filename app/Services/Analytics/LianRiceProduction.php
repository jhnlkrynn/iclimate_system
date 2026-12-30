<?php

namespace App\Services\Analytics;

use App\Models\RiceProduction;
use App\Support\BusinessClock;
use App\Support\LianBarangays;
use App\Support\RecordProvenance;
use App\Support\RiceSeason;
use App\Support\SampleData;
use App\Support\SchemaCache;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * MAO dashboard > Rice Production by Season: total tons for all of Lian, one point per rice season.
 *
 * Most rows of rice_productions are one municipal season total of the MAO planting summary, split across barangays
 * (RecordProvenance::DERIVED_REMARK, docs/data-quality/rice-productions.md). Adding the parts back gives the municipal
 * total; a single part is not a barangay's harvest and is never shown here. So a season counts only when
 *   - it has that summary: the sum of its parts (other entries of the season are already inside the total), or
 *   - every one of Lian's barangays entered its tons: their sum.
 * Any other season is a gap (null), never zero. Demo and sample rows are left out. Nothing is changed or filled in.
 *
 * A Dry season is stored under the year it starts (Dry 2020 = Nov 2020 to Apr 2021).
 */
final class LianRiceProduction
{
    /**
     * @return array{state: string, seasons?: list<array{season: string, year: int, tons: ?float, area: ?float, reported: int}>, barangays?: int}
     */
    public function bySeason(): array
    {
        if (! SchemaCache::hasTable('rice_productions')) {
            return ['state' => 'nodata'];
        }
        $rows = SampleData::without(RiceProduction::query(), 'rice_productions')->whereIn('season', [RiceSeason::WET, RiceSeason::DRY])->whereNotNull('year')
            ->where(fn ($q) => $q->whereNull('remarks')->orWhere('remarks', 'not like', '['.RecordProvenance::DEMO_MARKER.']%'))
            ->orderBy('id')->get(['id', 'barangay', 'year', 'season', 'irrigation_type', 'area_hectares', 'total_production', 'remarks']);
        $bySeason = $rows->groupBy(fn (RiceProduction $row): string => $row->season.'|'.$row->year)->map(fn (Collection $set): array => $this->total($set->toBase()));
        $recorded = $rows->filter(fn (RiceProduction $row): bool => $bySeason[$row->season.'|'.$row->year]['tons'] !== null);
        if ($recorded->isEmpty()) {
            return ['state' => 'nodata'];
        }

        // Every season from the first total to the last season that is over, so a missing one shows as a gap.
        $current = RiceSeason::window(BusinessClock::now());
        $last = max((int) $rows->max('year'), $current['start']->year);
        $seasons = [];
        for ($year = (int) $recorded->min('year'); $year <= $last; $year++) {
            foreach ([RiceSeason::WET, RiceSeason::DRY] as $season) {
                $total = $bySeason->get($season.'|'.$year, ['tons' => null, 'area' => null, 'reported' => 0]);
                $over = CarbonImmutable::create($year, $season === RiceSeason::WET ? 5 : 11, 1)->toDateString() < $current['start']->toDateString();
                if ($seasons === [] && $total['tons'] === null || ! $over && $total['tons'] === null) {
                    continue;
                }
                $seasons[] = ['season' => $season, 'year' => $year] + $total;
            }
        }

        return ['state' => 'ok', 'seasons' => $seasons, 'barangays' => count(LianBarangays::all())];
    }

    /**
     * @param  Collection<int, RiceProduction>  $rows  one season's records
     * @return array{tons: ?float, area: ?float, reported: int}
     */
    private function total(Collection $rows): array
    {
        $summary = $rows->filter(fn (RiceProduction $row): bool => str_starts_with((string) $row->remarks, RecordProvenance::DERIVED_REMARK));
        if ($summary->isNotEmpty()) {
            return $this->sum($summary) + ['reported' => count(LianBarangays::all())];
        }
        // The same barangay and farm type entered twice counts once (the newest entry).
        $entered = $rows->filter(fn (RiceProduction $row): bool => (float) $row->total_production > 0 && LianBarangays::canonicalName($row->barangay) !== null)
            ->sortByDesc('id')->unique(fn (RiceProduction $row): string => LianBarangays::canonicalName($row->barangay).'|'.$row->irrigation_type);
        $reported = $entered->map(fn (RiceProduction $row): ?string => LianBarangays::canonicalName($row->barangay))->unique()->count();

        return ($reported === count(LianBarangays::all()) ? $this->sum($entered) : ['tons' => null, 'area' => null]) + ['reported' => $reported];
    }

    /**
     * A sum is only a total when every part of it has a value.
     *
     * @param  Collection<int, RiceProduction>  $rows
     * @return array{tons: ?float, area: ?float}
     */
    private function sum(Collection $rows): array
    {
        $add = fn (string $column): ?float => $rows->contains(fn (RiceProduction $row): bool => $row->{$column} === null)
            ? null : round((float) $rows->sum(fn (RiceProduction $row): float => (float) $row->{$column}), 2);

        return ['tons' => $add('total_production'), 'area' => $add('area_hectares')];
    }
}
