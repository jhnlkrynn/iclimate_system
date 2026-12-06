<?php

namespace App\Services\Prediction;

use App\Models\HistoricalRiceProduction;
use App\Models\RiceProduction;
use App\Support\LianBarangays;
use App\Support\RecordProvenance;
use App\Support\RiceSeason;
use App\Support\SchemaCache;
use Carbon\CarbonImmutable;

/**
 * Baseline yield estimate (adviser-approved fallback, 2026-12-06): used only while no yield model passes the accuracy
 * gate (YieldModelGate::usesBaseline()). It is an average of past harvests, never a model prediction, and is always
 * labelled so.
 *
 *  - t/ha  = average actual yield of the last 5 seasons of the same type (Wet / Dry) before the season asked for,
 *            for the barangay; all of Lian when the barangay has fewer than 3 such seasons on record;
 *  - range = lowest to highest of those seasons;
 *  - farm type: x Batangas (PSA) farm-type yield / Batangas all-palay yield over the same seasons (PsaFarmTypeRatio);
 *  - tons  = t/ha x farm area.
 *
 * Season yields, oldest source first, one value per season (a later source only fills a season the earlier ones lack):
 *  - all of Lian: the MAO municipal planting summary 2020-2025 (production / area per season), then the MAO barangay
 *    workbook's season totals (historical_rice_productions), then validated MAO Rice Production records;
 *  - a barangay: the MAO barangay workbook, then validated MAO Rice Production records of that barangay.
 *
 * heldOut() scores the same rule on past seasons, each predicted only from the seasons before it.
 */
final class YieldBaselineEstimate
{
    public const METHOD = 'baseline';

    public const SEASONS = 5;

    public const MIN_BARANGAY_SEASONS = 3;

    public const MUNICIPAL_FILE = 'database/seeders/data/mao-planting-summary-2020-2025.csv';

    public const SOURCE_MUNICIPAL = 'MAO Lian municipal planting summary 2020-2025';

    public const SOURCE_WORKBOOK = 'MAO Lian barangay rice production workbook (WS 2024 - DS 2025-26)';

    public const SOURCE_RECORDS = 'Validated MAO Rice Production records';

    public const LEVEL_BARANGAY = 'barangay';

    public const LEVEL_LIAN = 'lian';

    /** @var array<string, array<string, array<string, mixed>>> */
    private array $memo = [];

    public function __construct(private readonly PsaFarmTypeRatio $psa) {}

    /**
     * @return array<string, mixed>|null null when no past season of that type is on record
     */
    public function estimate(string $season, CarbonImmutable $targetMonth, ?string $barangay = null, ?string $farmType = null, ?float $area = null): ?array
    {
        $season = $season === RiceSeason::DRY ? RiceSeason::DRY : RiceSeason::WET;
        $start = $season === RiceSeason::DRY ? $targetMonth->year - 1 : $targetMonth->year;
        $target = self::order($season, $start);
        $canonical = $barangay !== null ? (LianBarangays::canonicalName($barangay) ?: null) : null;

        [$level, $used] = $this->pick($season, $target, $canonical);
        if ($used === []) {
            return null;
        }
        $values = array_column($used, 't_ha');
        $labels = array_column($used, 'label');
        $base = array_sum($values) / count($values);
        $ratio = $this->psa->factor($farmType, $labels);
        $factor = $ratio['factor'];
        $tHa = round($base * $factor, 2);
        $low = round(min($values) * $factor, 2);
        $high = round(max($values) * $factor, 2);
        $sources = array_values(array_unique(array_column($used, 'source')));
        // Scored the way it is used: a farm or barangay estimate against barangay records, a municipal one against
        // Lian's season totals.
        $heldOut = $this->heldOut($canonical !== null ? self::LEVEL_BARANGAY : self::LEVEL_LIAN);

        return [
            'method' => self::METHOD,
            't_ha' => $tHa,
            'low' => $low,
            'high' => $high,
            'total_tons' => $area !== null && $area > 0 ? round($tHa * $area, 2) : null,
            'area_hectares' => $area,
            'season' => $season,
            'season_count' => count($used),
            'level' => $level,
            'barangay' => $level === self::LEVEL_BARANGAY ? $canonical : null,
            'seasons_used' => array_map(fn (array $s): array => ['label' => $s['label'], 't_ha' => round($s['t_ha'], 2), 'source' => $s['source']], $used),
            'data_from' => $labels[0],
            'data_to' => $labels[count($labels) - 1],
            'sources' => $sources,
            'average_before_farm_type' => round($base, 2),
            'farm_type' => $ratio['farm_type'],
            'farm_type_factor' => $factor,
            'psa' => $ratio,
            'held_out' => $heldOut,
            'label' => self::label(count($used), $season),
        ];
    }

    /** "Based on the average of past 5 wet seasons, not a model prediction." in the current language. */
    public static function label(int $count, string $season, ?string $locale = null): string
    {
        return __('yield_request.baseline.label', [
            'count' => $count,
            'season' => __('yield_request.baseline.season_'.($season === RiceSeason::DRY ? 'dry' : 'wet'), [], $locale),
        ], $locale);
    }

    /**
     * The rule scored on past seasons, each predicted only from the seasons before it (never from itself or later).
     * Lian level: every Lian season with an earlier season of its type. Barangay level: every barangay season in the
     * MAO workbook, predicted the way a barangay request is (its own seasons when it has 3, else all of Lian).
     * The farm-type factor is not part of the score: no Lian record has a farm type to check it against.
     *
     * @return array{level: string, mae: ?float, rmse: ?float, count: int, from: ?string, to: ?string}
     */
    public function heldOut(string $level): array
    {
        $errors = [];
        $labels = [];
        if ($level === self::LEVEL_LIAN) {
            foreach ($this->lianSeasons() as $s) {
                $before = self::lastBefore($this->lianSeasons(), $s['season'], $s['order']);
                if ($before !== []) {
                    $errors[] = $s['t_ha'] - array_sum(array_column($before, 't_ha')) / count($before);
                    $labels[$s['order']] = $s['label'];
                }
            }
        } else {
            foreach ($this->workbookRows() as $row) {
                [, $before] = $this->pick($row['season'], $row['order'], $row['raw_barangay']);
                if ($before !== []) {
                    $errors[] = $row['t_ha'] - array_sum(array_column($before, 't_ha')) / count($before);
                    $labels[$row['order']] = $row['label'];
                }
            }
        }
        ksort($labels);
        $n = count($errors);

        return [
            'level' => $level,
            'mae' => $n ? round(array_sum(array_map('abs', $errors)) / $n, 4) : null,
            'rmse' => $n ? round(sqrt(array_sum(array_map(fn (float $e): float => $e * $e, $errors)) / $n), 4) : null,
            'count' => $n,
            'from' => $labels === [] ? null : reset($labels),
            'to' => $labels === [] ? null : end($labels),
        ];
    }

    /**
     * @return array{0: string, 1: list<array<string, mixed>>} the level used and the seasons averaged
     */
    private function pick(string $season, int $targetOrder, ?string $barangay): array
    {
        if ($barangay !== null) {
            $own = self::lastBefore($this->barangaySeasons($barangay), $season, $targetOrder);
            if (count($own) >= self::MIN_BARANGAY_SEASONS) {
                return [self::LEVEL_BARANGAY, $own];
            }
        }

        return [self::LEVEL_LIAN, self::lastBefore($this->lianSeasons(), $season, $targetOrder)];
    }

    /**
     * @param  array<int, array<string, mixed>>  $seasons  keyed by order
     * @return list<array<string, mixed>> the last 5 seasons of the type before the target, oldest first
     */
    private static function lastBefore(array $seasons, string $season, int $targetOrder): array
    {
        $same = array_filter($seasons, fn (array $s): bool => $s['season'] === $season && $s['order'] < $targetOrder);
        ksort($same);

        return array_values(array_slice($same, -self::SEASONS));
    }

    /** Chronological position of a season: Wet Y, then Dry Y-(Y+1). */
    private static function order(string $season, int $startYear): int
    {
        return $startYear * 2 + ($season === RiceSeason::DRY ? 1 : 0);
    }

    private static function seasonLabel(string $season, int $startYear): string
    {
        return $season === RiceSeason::DRY
            ? 'DS '.$startYear.'-'.substr((string) ($startYear + 1), -2)
            : 'WS '.$startYear;
    }

    /** @return array<string, mixed> */
    private static function entry(string $season, int $startYear, float $tHa, string $source): array
    {
        return ['season' => $season, 'start' => $startYear, 'order' => self::order($season, $startYear), 'label' => self::seasonLabel($season, $startYear), 't_ha' => $tHa, 'source' => $source];
    }

    /** @return array<int, array<string, mixed>> Lian season yields keyed by order */
    public function lianSeasons(): array
    {
        if (isset($this->memo['lian'])) {
            return $this->memo['lian'];
        }
        $out = [];
        foreach ($this->municipalSummary() as $order => $s) {
            $out[$order] = $s;
        }
        $totals = [];
        foreach ($this->workbookRows() as $row) {
            if ($row['area'] !== null && $row['tons'] !== null) {
                $totals[$row['order']]['area'] = ($totals[$row['order']]['area'] ?? 0) + $row['area'];
                $totals[$row['order']]['tons'] = ($totals[$row['order']]['tons'] ?? 0) + $row['tons'];
                $totals[$row['order']]['row'] = $row;
            }
        }
        foreach ($totals as $order => $t) {
            if (! isset($out[$order]) && $t['area'] > 0) {
                $out[$order] = self::entry($t['row']['season'], $t['row']['start'], $t['tons'] / $t['area'], self::SOURCE_WORKBOOK);
            }
        }
        foreach ($this->recordSeasons(null) as $order => $s) {
            $out[$order] ??= $s;
        }
        ksort($out);

        return $this->memo['lian'] = $out;
    }

    /** @return array<int, array<string, mixed>> one barangay's season yields keyed by order */
    public function barangaySeasons(string $barangay): array
    {
        $key = 'brgy:'.$barangay;
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }
        $upper = mb_strtoupper(trim($barangay));
        $out = [];
        foreach ($this->workbookRows() as $row) {
            if (mb_strtoupper(trim($row['raw_barangay'])) === $upper) {
                $out[$row['order']] = self::entry($row['season'], $row['start'], $row['t_ha'], self::SOURCE_WORKBOOK);
            }
        }
        foreach ($this->recordSeasons($barangay) as $order => $s) {
            $out[$order] ??= $s;
        }
        ksort($out);

        return $this->memo[$key] = $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function municipalSummary(): array
    {
        $path = base_path(self::MUNICIPAL_FILE);
        if (! is_file($path)) {
            return [];
        }
        $sums = [];
        $header = null;
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $cells = str_getcsv($line);
            if ($header === null) {
                $header = $cells;

                continue;
            }
            $row = array_combine($header, array_pad($cells, count($header), '')) ?: [];
            if (! is_numeric($row['area_ha'] ?? null) || ! is_numeric($row['production_t'] ?? null) || ! preg_match('/^(WS|DS) (\d{4})/', (string) ($row['season_label'] ?? ''), $m)) {
                continue;
            }
            $season = $m[1] === 'DS' ? RiceSeason::DRY : RiceSeason::WET;
            $order = self::order($season, (int) $m[2]);
            $sums[$order] = [
                'season' => $season, 'start' => (int) $m[2],
                'area' => ($sums[$order]['area'] ?? 0) + (float) $row['area_ha'],
                'tons' => ($sums[$order]['tons'] ?? 0) + (float) $row['production_t'],
            ];
        }
        $out = [];
        foreach ($sums as $order => $s) {
            if ($s['area'] > 0) {
                $out[$order] = self::entry($s['season'], $s['start'], $s['tons'] / $s['area'], self::SOURCE_MUNICIPAL);
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> the MAO workbook's barangay seasons that have a yield */
    private function workbookRows(): array
    {
        if (isset($this->memo['workbook'])) {
            return $this->memo['workbook'];
        }
        $rows = rescue(fn () => SchemaCache::hasTable('historical_rice_productions')
            ? HistoricalRiceProduction::query()->whereNotNull('average_yield_t_per_hectare')->where('average_yield_t_per_hectare', '>', 0)->get()
            : collect(), collect(), false);
        $out = [];
        foreach ($rows as $r) {
            $season = strtoupper((string) $r->season) === 'DS' ? RiceSeason::DRY : RiceSeason::WET;
            $out[] = [
                'season' => $season,
                'start' => (int) $r->season_year,
                'order' => self::order($season, (int) $r->season_year),
                'label' => self::seasonLabel($season, (int) $r->season_year),
                'raw_barangay' => (string) $r->barangay,
                'barangay' => LianBarangays::canonicalName((string) $r->barangay) ?: (string) $r->barangay,
                't_ha' => (float) $r->average_yield_t_per_hectare,
                'area' => $r->area_planted_hectares !== null ? (float) $r->area_planted_hectares : null,
                'tons' => $r->total_production_tons !== null ? (float) $r->total_production_tons : null,
            ];
        }

        return $this->memo['workbook'] = $out;
    }

    /**
     * Season yields from validated MAO Rice Production records (area-weighted where the area is recorded). The MAO
     * stores a Dry season under the year it starts.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recordSeasons(?string $barangay): array
    {
        $all = $this->memo['records'] ??= rescue(function (): array {
            if (! SchemaCache::hasTable('rice_productions')) {
                return [];
            }
            $classes = RecordProvenance::riceClasses();

            return RiceProduction::query()->whereNotNull('yield_per_hectare')->where('yield_per_hectare', '>', 0)->whereNotNull('year')
                ->whereIn('season', [RiceSeason::WET, RiceSeason::DRY])
                ->get(['id', 'barangay', 'season', 'year', 'yield_per_hectare', 'area_hectares'])
                ->filter(fn (RiceProduction $r): bool => ($classes[$r->getKey()] ?? null) === RecordProvenance::VERIFIED)
                ->map(fn (RiceProduction $r): array => [
                    'barangay' => LianBarangays::canonicalName($r->barangay),
                    'season' => $r->season, 'start' => (int) $r->year,
                    't_ha' => (float) $r->yield_per_hectare, 'area' => $r->area_hectares !== null ? (float) $r->area_hectares : null,
                ])->values()->all();
        }, [], false);

        $groups = [];
        foreach ($all as $r) {
            if ($barangay !== null && $r['barangay'] !== $barangay) {
                continue;
            }
            $groups[self::order($r['season'], $r['start'])][] = $r;
        }
        $out = [];
        foreach ($groups as $order => $list) {
            $weighted = array_filter($list, fn (array $r): bool => $r['area'] !== null && $r['area'] > 0);
            $tHa = $weighted !== [] && count($weighted) === count($list)
                ? array_sum(array_map(fn (array $r): float => $r['t_ha'] * $r['area'], $list)) / array_sum(array_column($list, 'area'))
                : array_sum(array_column($list, 't_ha')) / count($list);
            $out[$order] = self::entry($list[0]['season'], $list[0]['start'], $tHa, self::SOURCE_RECORDS);
        }

        return $out;
    }
}
