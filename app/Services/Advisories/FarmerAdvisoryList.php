<?php

namespace App\Services\Advisories;

use App\Models\PlantingAdvisory;
use App\Support\FarmerAdvisoryView;
use Illuminate\Support\Collection;

/** Which active advisories a farmer sees: the Advisories page and the Home count use the same list. */
class FarmerAdvisoryList
{
    /**
     * One card per advice from the same source. PAGASA's daily forecast and its weekly outlooks often lead to the same "What to do", so the
     * farmer reads it once: from the most serious advisory, then the nearest place, then the newest. The others stay
     * saved (the MAO finds them under "All") and take over when the shown one ends. Warnings of moderate
     * severity or higher, and anything the MAO wrote, are always shown.
     *
     * @param  Collection<int, PlantingAdvisory>  $rows
     * @return Collection<int, PlantingAdvisory>
     */
    public static function onePerAdvice(Collection $rows, ?string $barangay): Collection
    {
        $seen = [];

        return $rows->sortBy(fn (PlantingAdvisory $a): array => self::order($a, $barangay))
            ->filter(function (PlantingAdvisory $a) use (&$seen): bool {
                $advice = (new FarmerAdvisoryView($a, 'en'))->farmerAction('en');
                // Same source only: advisories without a clear hazard share general steps although their subjects differ.
                $source = str_contains(strtolower((string) $a->source), 'pagasa') ? 'pagasa' : (string) $a->source;
                $key = strtolower(($a->advisory_type ?: $a->type).'|'.$source.'|'.trim((string) preg_replace('/\s+/', ' ', $advice)));
                $always = ! $a->generated_automatically || ! in_array($a->severity, ['low', 'information'], true);
                $repeated = $advice !== '' && isset($seen[$key]);
                $seen[$key] = true;

                return $always || ! $repeated;
            })
            ->values();
    }

    /**
     * One advisory per kind (Planting, Weather, Watering ...; owner, 2026-12-30): the most serious, then the nearest
     * place, then the newest. Warnings (moderate or higher) and anything the MAO wrote are never left out; when a kind
     * has one of those, its ordinary automatic advisories are not shown beside it.
     *
     * @param  Collection<int, PlantingAdvisory>  $rows
     * @return Collection<int, PlantingAdvisory>
     */
    public static function onePerKind(Collection $rows, ?string $barangay): Collection
    {
        return $rows->groupBy(fn (PlantingAdvisory $a): string => strtolower((string) ($a->advisory_type ?: $a->type)))
            ->flatMap(function (Collection $kind) use ($barangay): Collection {
                $always = $kind->filter(fn (PlantingAdvisory $a): bool => ! $a->generated_automatically || ! in_array($a->severity, ['low', 'information'], true));

                return $always->isNotEmpty() ? $always->values()
                    : $kind->sortBy(fn (PlantingAdvisory $a): array => self::order($a, $barangay))->take(1)->values();
            })
            ->values();
    }

    /** Is an advisory in effect for this barangay (or all of Lian) that warns of rain or tells farmers to hold off spraying? */
    public static function rainIsNear(?string $barangay): bool
    {
        return rescue(fn (): bool => self::warnsOfRain(PlantingAdvisory::query()->active()->latestRuns()->forBarangay($barangay)->get()), false, false);
    }

    /** @param  iterable<PlantingAdvisory>  $advisories */
    public static function warnsOfRain(iterable $advisories): bool
    {
        foreach ($advisories as $advisory) {
            $advice = (new FarmerAdvisoryView($advisory, 'en'))->farmerAction('en');
            if (preg_match("/(don't|do not|avoid|pause|hold off on) (spray|fertiliz)|drain the field|let the water out of the field|harvest (mature|your ripe) palay now/i", $advice)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Most severe first; within a severity the nearest place first (own barangay, Lian, province, region, national
     * outlook), then newest.
     *
     * @return array{int, int, int}
     */
    public static function order(PlantingAdvisory $a, ?string $barangay): array
    {
        return [
            ['critical' => 0, 'high' => 1, 'moderate' => 2, 'low' => 3, 'information' => 4][$a->severity] ?? 5,
            match (true) {
                $barangay !== null && $a->target_barangay === $barangay => 0,
                str_contains(strtolower((string) data_get($a->metadata, 'scope_name')), 'national') => 5,
                default => ['barangay' => 1, 'municipality' => 2, 'province' => 3, 'regional' => 4, 'national' => 5][data_get($a->metadata, 'scope_type', 'municipality')] ?? 2,
            },
            -($a->published_at?->timestamp ?? 0),
        ];
    }

    /**
     * Merge duplicate or near-identical advisories with the same source, validity dates, and target barangay.
     *
     * @param  Collection<int, PlantingAdvisory>  $rows
     * @return Collection<int, PlantingAdvisory>
     */
    public static function withoutRepeats(Collection $rows): Collection
    {
        $kept = collect();
        $signatures = [];
        $autoTypeBarangay = [];

        foreach ($rows as $row) {
            $typeKey = strtolower(trim((string) ($row->advisory_type ?: $row->type)));
            $barangayKey = strtolower(trim((string) $row->target_barangay));

            // Automated advisories of the same type, source family (PAGASA vs local guidance), and barangay/municipal
            // scope must not contradict or duplicate each other: keep only the newest one.
            if ($row->generated_automatically) {
                $sourceLower = strtolower(trim((string) $row->source));
                $sourceGroup = str_contains($sourceLower, 'pagasa') ? 'pagasa' : 'local';
                $autoKey = $typeKey.'|'.$sourceGroup.'|'.$barangayKey;
                // PAGASA bulletins share one type, so a newer outlook must never hide a rain or thunderstorm warning:
                // only a newer issue of the same bulletin for the same area ("Advisory No. 4" after "No. 3") replaces it.
                if ($sourceGroup === 'pagasa') {
                    $autoKey .= '|'.trim((string) preg_replace('/\s*(no\.?|#)?\s*\d+\w*/i', ' ', strtolower((string) $row->title)))
                        .'|'.strtolower(trim((string) data_get($row->metadata, 'scope_name', '')));
                }
                if (isset($autoTypeBarangay[$autoKey])) {
                    continue;
                }
                $autoTypeBarangay[$autoKey] = true;
            }

            $bucket = implode('|', [
                $typeKey,
                strtolower(trim((string) $row->severity)),
                strtolower(trim((string) $row->source)),
                $row->valid_from?->toDateString() ?? '',
                $row->valid_until?->toDateString() ?? '',
                $barangayKey,
                strtolower(trim((string) data_get($row->metadata, 'scope_type', ''))),
                strtolower(trim((string) data_get($row->metadata, 'scope_name', ''))),
            ]);
            $norm = preg_replace('/\b(will have|will be|skies|the|and|with|over|of|in)\b/', ' ', strtolower($row->title.' '.$row->displaySummary()));
            $norm = preg_replace('/\b\d+(?:\.\d+)?\b/', '#', (string) $norm);
            $norm = trim((string) preg_replace('/[^a-z#]+/', ' ', (string) $norm));

            $duplicate = false;
            foreach ($signatures[$bucket] ?? [] as $prevNorm) {
                if ($norm === $prevNorm) {
                    $duplicate = true;
                    break;
                }
                similar_text($norm, $prevNorm, $pct);
                if ($pct >= 78.0) {
                    $duplicate = true;
                    break;
                }
            }

            if ($duplicate) {
                continue;
            }

            $signatures[$bucket][] = $norm;
            $kept->push($row);
        }

        return self::onePerPrediction($kept->values());
    }

    /**
     * Panel revision: ordinary automatic forecasts for the same dates with the same prediction and the same steps are one card, the one for
     * the place nearest to Lian. Warnings (moderate or higher) and anything the MAO wrote are never merged here.
     *
     * @param  Collection<int, PlantingAdvisory>  $rows
     * @return Collection<int, PlantingAdvisory>
     */
    private static function onePerPrediction(Collection $rows): Collection
    {
        $seen = [];
        $repeated = [];
        foreach ($rows->sortBy(fn (PlantingAdvisory $a): array => self::order($a, null)) as $row) {
            if (! $row->generated_automatically || ! in_array($row->severity, ['low', 'information'], true)) {
                continue;
            }
            $key = strtolower(implode('|', [
                $row->advisory_type ?: $row->type,
                str_contains(strtolower((string) $row->source), 'pagasa') ? 'pagasa' : 'local',
                $row->target_barangay,
                $row->valid_from?->copy()->timezone('Asia/Manila')->toDateString(),
                $row->valid_until?->copy()->timezone('Asia/Manila')->toDateString(),
                (new FarmerAdvisoryView($row, 'en'))->farmerEffect(),
                (new FarmerAdvisoryView($row, 'en'))->farmerAction('en'),   // different steps are different advice
            ]));
            if (isset($seen[$key])) {
                $repeated[] = $row->getKey();
            }
            $seen[$key] = true;
        }

        return $rows->reject(fn (PlantingAdvisory $a): bool => in_array($a->getKey(), $repeated, true))->values();
    }
}
