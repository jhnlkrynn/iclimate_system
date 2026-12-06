<?php

namespace App\Services\Prediction;

use Illuminate\Support\Facades\Cache;

/**
 * Farm-type adjustment for the baseline estimate (adviser-approved fallback, 2026-12-06): how irrigated and rainfed
 * palay yields compare in Batangas, from PSA OpenSTAT (province figures by ecosystem and semester).
 *
 * Lian's own records have no farm type, so the Lian average mixes both. The factor puts that average on one farm
 * type: factor = Batangas average of that farm type / Batangas average of all palay, over the same seasons the
 * baseline averaged. It is a province ratio, not a Lian measurement, and is always shown with its source.
 *
 * Data: storage/datasets/external/psa-batangas-palay-ecosystem-seasons.csv
 * (built by research/build_psa_ecosystem_seasons_2026_12_06.py; sources in research/data/SOURCES.md).
 */
final class PsaFarmTypeRatio
{
    public const FILE = 'storage/datasets/external/psa-batangas-palay-ecosystem-seasons.csv';

    public const SOURCE = 'PSA OpenSTAT, Batangas palay production and area harvested by ecosystem and semester';

    /** @return array<string, array{irrigated: ?float, rainfed: ?float, all: ?float}> keyed by season label (WS 2024, DS 2024-25) */
    public function seasons(): array
    {
        $path = base_path(self::FILE);
        if (! is_file($path)) {
            return [];
        }

        return Cache::rememberForever('psa-farm-type-ratio:v1:'.filemtime($path).':'.filesize($path), function () use ($path): array {
            $out = [];
            $header = null;
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                if (str_starts_with($line, '#')) {
                    continue;
                }
                $cells = str_getcsv($line);
                if ($header === null) {
                    $header = $cells;

                    continue;
                }
                $row = array_combine($header, array_pad($cells, count($header), '')) ?: [];
                $num = fn (string $key): ?float => is_numeric($row[$key] ?? null) ? (float) $row[$key] : null;
                $out[(string) $row['label']] = ['irrigated' => $num('irrigated_t_ha'), 'rainfed' => $num('rainfed_t_ha'), 'all' => $num('all_palay_t_ha')];
            }

            return $out;
        });
    }

    /**
     * @param  list<string>  $labels  the seasons the baseline averaged (WS 2021, DS 2021-22, ...)
     * @return array{factor: float, farm_type: ?string, irrigated: ?float, rainfed: ?float, all: ?float, seasons: int, source: string}
     */
    public function factor(?string $farmType, array $labels): array
    {
        $type = match (strtolower(trim((string) $farmType))) {
            'irrigated' => 'irrigated',
            'rainfed' => 'rainfed',
            default => null,
        };
        $data = $this->seasons();
        $rows = array_values(array_filter(array_map(fn (string $l): ?array => $data[$l] ?? null, $labels),
            fn (?array $r): bool => $r !== null && $r['irrigated'] !== null && $r['rainfed'] !== null && $r['all'] !== null && $r['all'] > 0));
        $mean = fn (string $k): ?float => $rows === [] ? null : round(array_sum(array_column($rows, $k)) / count($rows), 2);
        $irrigated = $mean('irrigated');
        $rainfed = $mean('rainfed');
        $all = $mean('all');
        $factor = 1.0;
        if ($type !== null && $all !== null && $all > 0) {
            $value = $type === 'irrigated' ? $irrigated : $rainfed;
            $factor = $value !== null ? round($value / $all, 4) : 1.0;
        }

        return [
            'factor' => $factor,
            'farm_type' => $type === null ? null : ucfirst($type),
            'irrigated' => $irrigated,
            'rainfed' => $rainfed,
            'all' => $all,
            'seasons' => count($rows),
            'source' => self::SOURCE,
        ];
    }
}
