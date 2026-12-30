<?php

namespace App\Services\Farmer;

use App\Models\Farm;
use App\Models\FarmerPlantingSchedule;
use App\Models\PlantingAdvisory;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\Advisories\FarmerAdvisoryList;
use App\Services\Prediction\SeasonYield;
use App\Support\ActiveFarm;
use App\Support\FarmSize;
use App\Support\RiceSeason;
use App\Support\SampleData;
use App\Support\SchemaCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Farmer Home's key figures and its yield comparison (2026-10-08, Farmer – Naicel), from the farmer's own saved records
 * and the parts the page already shows. No provider is called and no model is run.
 *
 * Five tiles (2026-10-09). The farmer's own figures come first, each only when it exists (a missing one is asked for
 * in the notification bell):
 *   - farm:     the size of the farm being viewed (a known size in hectares, or the estimate the farmer picked);
 *   - crop:     days until planting, or days until harvest with how far the crop is, from the current planting plan;
 *   - expected: this season's expected harvest in tons = the expected yield (t/ha) × the farm's known size;
 *   - rain:     how many of the next days have rain, from the same 7-day forecast as the "Next 7 Days" card.
 * A farmer who has not saved a farm size or a planting plan yet would see only one or two of those, so the row is
 * filled up to MAX_TILES with figures about their place, which need nothing from the farmer:
 *   - risk:       the barangay's risk rating for this week (the same badge as the Barangay Risk card);
 *   - advisories: how many published advisories are in effect for the barangay or all of Lian;
 *   - hot:        the highest temperature in the next 7 days of the saved forecast;
 *   - season:     how many days are left in the current rice season;
 *   - usual:      Lian's usual rice yield for this month, from past records (not when the page's third card already
 *                 shows it, which it does for a farmer without an estimate of their own).
 * Every figure is a saved one; a figure that cannot be worked out is still left out, never shown as zero.
 *
 * The comparison is one small chart in t/ha: this season's estimate, the usual yield in Lian for this month, and the
 * farmer's last recorded harvest. It is shown with at least two of the three.
 */
class FarmerHomeKpis
{
    /** A plan whose harvest date passed this long ago without a recorded harvest is no longer "the current crop". */
    public const OVERDUE_DAYS = 60;

    /** How many tiles the row shows. */
    public const MAX_TILES = 5;

    public function __construct(private readonly SeasonYield $seasonYield, private readonly HistoricalYieldBenchmark $benchmark) {}

    /**
     * @param  ?Farm  $farm  the farm being viewed (null: no farms, or before the farms table exists)
     * @param  ?Farm  $onlyFarm  with two or more farms: the farm whose plans count; otherwise null (all of the farmer's plans)
     * @param  array<string, mixed>  $harvest  the page's expected-yield card (FarmerDashboardService::harvest)
     * @param  array<string, mixed>  $week  the page's 7-day forecast (FarmerDashboardService::week)
     * @param  ?array{risk?: array<string, mixed>, barangay?: ?string, forecast?: array<string, mixed>}  $place  the page's barangay risk card,
     *                                              the barangay and the saved daily forecast (FarmerHomeCharts::weather); with it the row is filled up to MAX_TILES
     * @return array{tiles: array<int, array<string, mixed>>, compare: array<string, mixed>}
     */
    public function for(User $user, ?Farm $farm, ?Farm $onlyFarm, array $harvest, array $week, CarbonImmutable $now, ?array $place = null): array
    {
        $area = rescue(fn (): ?float => $this->knownArea($user, $farm), null, false);

        $tiles = array_values(array_filter([
            rescue(fn (): ?array => $this->farmTile($user, $farm), null, false),
            rescue(fn (): ?array => $this->plantingsTile($user, $onlyFarm, $now), null, false),
            rescue(fn (): ?array => $this->cropTile($user, $onlyFarm, $now), null, false),
            rescue(fn (): ?array => $this->storedYieldTile($user, $farm, $now), null, false),
            rescue(fn (): ?array => $this->expectedTile($harvest, $area), null, false),
            rescue(fn (): ?array => $this->rainTile($week, (array) ($place['two_weeks'] ?? [])), null, false),
        ]));

        // Fill the row with the figures about the farmer's place, in this order, until there are MAX_TILES.
        // UAT Form A item 10 (2026-11-30): advisories in effect and the hottest day come first; risk has its own card.
        // Live UAT check (2026-11-30): advisories and the hottest day are always added (the UAT form names them; the
        // crop figure is shown in the dashboard hero, not as a card), then the rest fill up to MAX_TILES.
        if ($place !== null) {
            foreach (['advisoriesTile', 'hotTile', 'riskTile', 'seasonTile', 'usualTile'] as $filler) {
                $always = in_array($filler, ['advisoriesTile', 'hotTile'], true);
                if (! $always && count($tiles) >= self::MAX_TILES) {
                    break;
                }
                $tile = rescue(fn (): ?array => $this->{$filler}($place, $now), null, false);
                if ($tile !== null) {
                    $tiles[] = $tile;
                }
            }
        }

        return [
            'tiles' => $tiles,
            'compare' => rescue(fn (): array => $this->compare($user, $onlyFarm, $harvest, $now), ['state' => 'nodata'], false),
        ];
    }

    /** The farm's size as a measured number of hectares; null for an estimate or no size (never made up). */
    private function knownArea(User $user, ?Farm $farm): ?float
    {
        if ($farm !== null) {
            return $farm->knownHectares();
        }
        if (ActiveFarm::available()) {
            return null;                                              // the farmer has no farm yet
        }
        $area = (float) ($user->farmerProfile?->farm_area ?? 0);

        return $area > 0 ? $area : null;
    }

    /** @return array<string, mixed>|null */
    private function farmTile(User $user, ?Farm $farm): ?array
    {
        $tile = ['key' => 'farm', 'icon' => 'map', 'label' => __('farmer.kpis.farm.label'), 'href' => route('farmer.my-farm')];

        if ($farm === null) {
            $area = $this->knownArea($user, null);
            $profile = $user->farmerProfile;

            return $area === null ? null : $tile + ['value' => $this->number($area), 'unit' => 'ha', 'note' => $this->farmNote($profile?->farm_type, 1),
                'detail' => $this->detail(__('farmer.kpis.farm.label'), [
                    __('farmer.kpis.detail.barangay') => $user->registeredBarangay() ?: __('farms.no_barangay'),
                    __('farmer.kpis.detail.size') => $this->number($area).' ha',
                    __('farmer.kpis.detail.farm_type') => $this->typeLabel($profile?->farm_type),
                    __('farmer.kpis.detail.measured') => __('farmer.kpis.detail.method.profile'),
                ], link: route('profile.edit'))];
        }

        $farms = ActiveFarm::farms($user)->count();
        $note = $this->farmNote($farm->farm_type, $farms);
        // The summary panel: the farm's name, place, size, type and how the size was found.
        $detail = fn (string $size): array => $this->detail(__('farmer.kpis.farm.label'), array_filter([
            __('farmer.kpis.detail.farm_name') => (string) $farm->farm_name,
            __('farmer.kpis.detail.barangay') => $farm->barangay ?: __('farms.no_barangay'),
            __('farmer.kpis.detail.size') => $size,
            __('farmer.kpis.detail.farm_type') => $this->typeLabel($farm->farm_type),
            __('farmer.kpis.detail.measured') => __('farmer.kpis.detail.method.'.(in_array($farm->farm_size_method, Farm::SIZE_METHODS, true) ? $farm->farm_size_method : Farm::SIZE_UNKNOWN)),
            __('farmer.kpis.detail.farms') => $farms > 1 ? __('farmer.kpis.farm.farms', ['count' => $farms]) : null,
        ], fn ($value): bool => $value !== null && $value !== ''), link: route('farmer.farms.edit', $farm));
        if (($known = $farm->knownHectares()) !== null) {
            return $tile + ['value' => $this->number($known), 'unit' => 'ha', 'note' => $note, 'detail' => $detail($this->number($known).' ha')];
        }
        if ($farm->estimateRange() !== null) {
            // An estimate is shown as the range the farmer picked, and says it is an estimate.
            $range = FarmSize::rangeLabel((string) $farm->farm_size_estimate_range);

            return $tile + ['value' => $range, 'unit' => null,
                'note' => trim(__('farms.size.estimated').($note !== null ? ' · '.$note : '')), 'detail' => $detail($range)];
        }

        return null;
    }

    /** "Irrigated" / "Rainfed", or "Not added yet". */
    private function typeLabel(?string $type): string
    {
        return in_array($type, FarmerPlantingSchedule::FARM_TYPES, true) ? __('farmer.kpis.farm.type.'.strtolower($type)) : __('farms.size.not_added');
    }

    /**
     * What a tile's summary panel shows (dashboards/farmer/detail.blade.php): fact rows, an optional progress bar and
     * explanation, when the figure was last updated, and the page with the full details. Built from the same records
     * the tile itself reads, so opening a panel asks the server nothing.
     *
     * @param  array<string, string>  $rows
     * @return array<string, mixed>
     */
    private function detail(string $title, array $rows, ?string $text = null, ?int $progress = null, mixed $updatedAt = null, ?string $link = null): array
    {
        return ['title' => $title, 'rows' => $rows, 'text' => $text, 'progress' => $progress, 'updated_at' => $updatedAt, 'link' => $link];
    }

    /** "Irrigated" / "Rainfed", and "2 farms" when the farmer has more than one. */
    private function farmNote(?string $type, int $farms): ?string
    {
        $parts = [];
        if (in_array($type, FarmerPlantingSchedule::FARM_TYPES, true)) {
            $parts[] = __('farmer.kpis.farm.type.'.strtolower($type));
        }
        if ($farms > 1) {
            $parts[] = __('farmer.kpis.farm.farms', ['count' => $farms]);
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /** The farmer's planting plans (one farm's when given; plans older than farms count as the primary farm's). */
    private function plans(User $user, ?Farm $onlyFarm): Builder
    {
        return FarmerPlantingSchedule::query()
            ->where('user_id', $user->id)
            ->when($onlyFarm !== null && SchemaCache::hasColumn('farmer_planting_schedules', 'farm_id'), fn ($q) => $q->where(fn ($w) => $w->where('farm_id', $onlyFarm->getKey())
                ->when($onlyFarm->is_primary, fn ($p) => $p->orWhereNull('farm_id'))));
    }

    /**
     * TC-FDB-009: how many plantings are active, i.e. have a planting date and no harvest recorded yet (growing now or
     * planned). Left out when there are none, like every other tile.
     *
     * @return array<string, mixed>|null
     */
    private function plantingsTile(User $user, ?Farm $onlyFarm, CarbonImmutable $now): ?array
    {
        if (! SchemaCache::hasTable('farmer_planting_schedules')) {
            return null;
        }
        $today = $now->toDateString();
        $active = $this->plans($user, $onlyFarm)
            ->whereNotNull('planting_date')
            ->when(SchemaCache::hasColumn('farmer_planting_schedules', 'harvested_on'), fn ($q) => $q->whereNull('harvested_on'))
            ->when(SchemaCache::hasColumn('farmer_planting_schedules', 'actual_yield'), fn ($q) => $q->where(fn ($w) => $w->whereNull('actual_yield')->orWhere('actual_yield', '<=', 0)))
            ->get(['id', 'planting_date']);
        if ($active->isEmpty()) {
            return null;
        }
        $growing = $active->filter(fn ($plan): bool => CarbonImmutable::parse($plan->planting_date)->toDateString() <= $today)->count();
        $planned = $active->count() - $growing;
        $note = __('farmer.kpis.plantings.note', ['growing' => $growing, 'planned' => $planned]);

        return ['key' => 'plantings', 'icon' => 'sprout', 'href' => route('farmer.my-farm'), 'label' => __('farmer.kpis.plantings.label'),
            'value' => (string) $active->count(), 'unit' => trans_choice('farmer.kpis.plantings.unit', $active->count()), 'note' => $note,
            'detail' => $this->detail(__('farmer.kpis.plantings.label'), [
                __('farmer.kpis.plantings.growing') => (string) $growing,
                __('farmer.kpis.plantings.planned') => (string) $planned,
            ], __('farmer.kpis.plantings.text'), link: route('farmer.my-farm'))];
    }

    /**
     * From the newest planting plan that has no harvest recorded: days until planting, days until harvest (with how
     * much of the growing time has passed), or that the harvest date has passed.
     *
     * @return array<string, mixed>|null
     */
    private function cropTile(User $user, ?Farm $onlyFarm, CarbonImmutable $now): ?array
    {
        if (! SchemaCache::hasTable('farmer_planting_schedules')) {
            return null;
        }
        /** @var FarmerPlantingSchedule|null $plan */
        $plan = $this->plans($user, $onlyFarm)
            ->whereNotNull('planting_date')
            ->when(SchemaCache::hasColumn('farmer_planting_schedules', 'harvested_on'), fn ($q) => $q->whereNull('harvested_on'))
            ->when(SchemaCache::hasColumn('farmer_planting_schedules', 'actual_yield'), fn ($q) => $q->where(fn ($w) => $w->whereNull('actual_yield')->orWhere('actual_yield', '<=', 0)))
            ->orderByDesc('planting_date')->orderByDesc('id')->first();
        if (! $plan instanceof FarmerPlantingSchedule) {
            return null;
        }

        // Calendar dates in Manila time (the date columns hold a plain date).
        $today = CarbonImmutable::parse($now->toDateString());
        $planted = CarbonImmutable::parse($plan->planting_date);
        $harvest = ($date = $plan->harvestDateForPlanning()) ? CarbonImmutable::parse($date) : null;
        $day = fn (CarbonImmutable $d): string => $d->locale(app()->getLocale())->translatedFormat($d->year === $today->year ? 'M j' : 'M j, Y');
        $tile = ['key' => 'crop', 'icon' => 'sprout', 'href' => route('farmer.my-farm')];
        $variety = $plan->varietyLabel();
        $long = fn (CarbonImmutable $d): string => $d->locale(app()->getLocale())->translatedFormat('M j, Y');
        // The summary panel: the crop, its two dates, and where the harvest date comes from.
        $facts = fn (array $more): array => [
            __('farmer.kpis.detail.crop') => $variety ? __('farmer.kpis.detail.rice').' · '.$variety : __('farmer.kpis.detail.rice_no_variety'),
            __('farmer.kpis.detail.planting_date') => $long($planted),
            __('farmer.kpis.detail.harvest_date') => $harvest !== null ? $long($harvest) : __('farms.size.not_added'),
        ] + $more;
        $defaultDays = (int) config('farmer_dashboard.crop.default_duration_days', 115);
        $estimate = $harvest !== null && ! $plan->harvest_date_manual && $plan->scheduled_harvest_date !== null && $variety !== null
            ? $plan->varietyEstimate()
            : null;
        $basis = match (true) {
            $harvest === null => null,
            (bool) $plan->harvest_date_manual => __('farmer.kpis.detail.harvest_basis.manual'),
            $plan->scheduled_harvest_date !== null && $variety !== null && $estimate !== null && ($estimate['basis_code'] ?? 'default') !== 'default' => __('farmer.kpis.detail.harvest_basis.variety_maturity', [
                'variety' => $variety,
                'season' => mb_strtolower((string) __('rice_varieties.season_name.'.$estimate['season']), 'UTF-8'),
                'method' => mb_strtolower((string) __('rice_varieties.method_name.'.$estimate['method']), 'UTF-8'),
            ]),
            $plan->scheduled_harvest_date !== null => __('farmer.kpis.detail.harvest_basis.plan', ['days' => $defaultDays]),
            default => __('farmer.kpis.detail.harvest_basis.month'),
        };
        $link = route('farmer.planting-schedules.edit', $plan);

        if ($planted->gt($today)) {
            $days = (int) $today->diffInDays($planted);

            return $tile + ['phase' => 'planting', 'label' => __('farmer.kpis.crop.to_planting'), 'value' => (string) $days, 'unit' => trans_choice('farmer.kpis.days', $days),
                'note' => __('farmer.kpis.crop.planting_on', ['date' => $day($planted)]),
                'detail' => $this->detail(__('farmer.kpis.crop.to_planting'), $facts([__('farmer.kpis.detail.days_to_planting') => $days.' '.trans_choice('farmer.kpis.days', $days)]), $basis, link: $link)];
        }
        if ($harvest === null) {
            return null;
        }
        if ($harvest->lt($today)) {
            $late = (int) $harvest->diffInDays($today);

            return $late > self::OVERDUE_DAYS ? null : $tile + ['phase' => 'passed', 'label' => __('farmer.kpis.crop.passed'), 'value' => (string) $late, 'unit' => trans_choice('farmer.kpis.days_ago', $late),
                'note' => __('farmer.kpis.crop.record'),
                'detail' => $this->detail(__('farmer.kpis.crop.passed'), $facts([__('farmer.kpis.detail.days_since') => $late.' '.trans_choice('farmer.kpis.days_ago', $late)]),
                    __('farmer.kpis.crop.record'), 100, link: $link)];
        }

        $days = (int) $today->diffInDays($harvest);
        $total = (int) $planted->diffInDays($harvest);
        $progress = $total > 0 ? max(0, min(100, (int) round(($total - $days) / $total * 100))) : null;

        return $tile + ['phase' => 'harvest', 'label' => __('farmer.kpis.crop.to_harvest'), 'value' => (string) $days, 'unit' => trans_choice('farmer.kpis.days', $days),
            // The variety the date comes from, when the farmer recorded one ("Harvest around Feb 16 · NSIC Rc 480 (GSR 8)").
            'note' => __('farmer.kpis.crop.harvest_on', ['date' => $day($harvest)]).($variety ? ' · '.$variety : ''),
            'progress' => $progress,
            'detail' => $this->detail(__('farmer.kpis.crop.to_harvest'), $facts([__('farmer.kpis.detail.days_left') => $days.' '.trans_choice('farmer.kpis.days', $days)]),
                $basis, $progress, link: $link)];
    }

    /**
     * Expected harvest in tons: the expected yield (t/ha) times the farm's known size. Without a known size (an
     * estimate or none) no total is worked out.
     *
     * @param  array<string, mixed>  $harvest
     * @return array<string, mixed>|null
     */
    /**
     * TC-FDB-009 (2026-12-07): "Expected yield" = the farm's own stored estimate, i.e. the latest finished request of
     * the Yield Prediction page (analysis.yield) for the farm being viewed: its t/ha, season and farm. It is a saved
     * value (model estimate through the gate, or the labelled baseline); nothing is worked out here. A farmer with no
     * such request gets no tile (the row then may show the monthly "Yield outlook" instead).
     *
     * @return array<string, mixed>|null
     */
    private function storedYieldTile(User $user, ?Farm $farm, CarbonImmutable $now): ?array
    {
        // This season's estimate first; one for a coming season only when there is none (its season is named on the card).
        $stored = app(StoredFarmYieldEstimate::class);
        $record = ($farm !== null ? $stored->forSeason($user, $farm, $now) : null) ?? $stored->latest($user, $farm);
        if ($record === null) {
            return null;
        }

        $tHa = (float) $record->predicted_yield;
        $seasonText = StoredFarmYieldEstimate::seasonText($record, app()->getLocale());
        $farmName = trim((string) ($record->farm?->farm_name ?? $farm?->farm_name ?? ''));
        $baseline = $record->isBaseline();
        $note = trim(implode(' · ', array_filter([$farmName, $seasonText])));
        $low = $record->details['low'] ?? null;
        $high = $record->details['high'] ?? null;

        return ['key' => 'stored-yield', 'icon' => 'yield', 'href' => route('analysis.yield', array_filter(['farm_id' => $record->farm_id])),
            'label' => __('farmer.kpis.stored_yield.label'), 'value' => number_format($tHa, 2), 'unit' => 't/ha', 'note' => $note,
            'request_id' => $record->getKey(), 'baseline' => $baseline,
            'detail' => $this->detail(__('farmer.kpis.stored_yield.label'), array_filter([
                __('farmer.kpis.detail.farm_name') => $farmName,
                __('farmer.kpis.detail.season') => $seasonText,
                __('farmer.kpis.detail.yield_per_ha') => number_format($tHa, 2).' t/ha',
                __('farmer.kpis.stored_yield.range') => is_numeric($low) && is_numeric($high) ? number_format((float) $low, 2).'–'.number_format((float) $high, 2).' t/ha' : '',
                __('farmer.kpis.detail.estimated_tons') => $record->total_tons !== null ? number_format((float) $record->total_tons, 2).' t' : '',
                __('farmer.kpis.stored_yield.method') => $baseline ? __('yield_request.baseline.badge') : __('farmer.kpis.stored_yield.model'),
            ], fn (string $v): bool => $v !== ''), __('farmer.kpis.stored_yield.how'), updatedAt: $record->completed_at,
                link: route('analysis.yield', array_filter(['farm_id' => $record->farm_id])))];
    }

    private function expectedTile(array $harvest, ?float $area): ?array
    {
        if (($harvest['state'] ?? null) !== 'ok' || $area === null || ! is_numeric($harvest['yield'] ?? null)) {
            return null;
        }
        $tons = (float) $harvest['yield'] * $area;
        $value = number_format($tons, $tons < 10 ? 2 : 1);
        $unit = trans_choice('farmer.kpis.tons', $tons == 1.0 ? 1 : 2);
        $note = __('farmer.kpis.expected.note', ['yield' => number_format((float) $harvest['yield'], 2), 'area' => $this->number($area)]);

        return ['key' => 'expected', 'icon' => 'yield', 'href' => route('farmer.my-farm'), 'label' => __('farmer.kpis.expected.label'),
            'value' => $value, 'unit' => $unit, 'note' => $note,
            'detail' => $this->detail(__('farmer.kpis.expected.label'), array_filter([
                __('farmer.kpis.detail.estimated_tons') => $value.' '.$unit,
                __('farmer.kpis.detail.yield_per_ha') => number_format((float) $harvest['yield'], 2).' t/ha',
                __('farmer.kpis.detail.size') => $this->number($area).' ha',
                __('farmer.kpis.detail.computation') => $note.' = '.$value.' '.$unit,
                __('farmer.kpis.detail.season') => (string) ($harvest['season'] ?? ''),
                __('farmer.kpis.detail.compared') => (string) ($harvest['compare_label'] ?? ''),
            ], fn (string $v): bool => $v !== ''), __('farmer.kpis.detail.expected_how'), updatedAt: $harvest['ran_at'] ?? null,
                link: route('farmer.my-farm'))];
    }

    /**
     * How many of the forecast days have rain (light, moderate or heavy), and whether any has heavy rain.
     *
     * @param  array<string, mixed>  $week
     * @return array<string, mixed>|null
     */
    private function rainTile(array $week, array $twoWeeks = []): ?array
    {
        $days = collect($week['days'] ?? [])->filter(fn (array $d): bool => ($d['rain_key'] ?? null) !== null)->values();
        if (($week['state'] ?? null) !== 'ok' || $days->isEmpty()) {
            return null;
        }

        $weekSummary = $this->summarizeRainRange($days, 'week');
        $twoWeekDays = collect($twoWeeks['days'] ?? [])->filter(fn (array $d): bool => ($d['rain_key'] ?? null) !== null)->take(14)->values();
        $hasTwoWeeks = $twoWeekDays->count() > 7;
        $twoWeeksSummary = $hasTwoWeeks
            ? $this->summarizeRainRange($twoWeekDays, '2weeks')
            : [
                'available' => false,
                'unavailable_note' => __('farmer.kpis.rain.not_available'),
                'label' => __('farmer.kpis.rain.label', ['days' => 14]),
                'of' => __('farmer.kpis.rain.of', ['days' => 14]),
                'link' => route('heat-map.index', ['range' => '2weeks']),
            ];

        $detail = $this->detail(
            $weekSummary['label'],
            $weekSummary['rows'],
            $weekSummary['note'],
            link: $weekSummary['link']
        );
        $detail['ranges'] = [
            'week' => $weekSummary,
            '2weeks' => $twoWeeksSummary,
        ];

        return [
            'key' => 'rain',
            'icon' => 'rain',
            'href' => $weekSummary['link'],
            'label' => $weekSummary['label'],
            'value' => (string) $weekSummary['count'],
            'unit' => $weekSummary['of'],
            'note' => $weekSummary['note'],
            'ranges' => [
                'week' => $weekSummary,
                '2weeks' => $twoWeeksSummary,
            ],
            'detail' => $detail,
        ];
    }

    /**
     * Build summary counts, rows, and links for a 7-day or 14-day rain range.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $days
     * @return array<string, mixed>
     */
    private function summarizeRainRange(\Illuminate\Support\Collection $days, string $range): array
    {
        $rainy = $days->filter(fn (array $d): bool => $d['rain_key'] !== 'none')->count();
        $heavy = $days->filter(fn (array $d): bool => ! empty($d['heavy']) || $d['rain_key'] === 'heavy')->count();
        $note = $heavy > 0 ? trans_choice('farmer.kpis.rain.heavy', $heavy, ['count' => $heavy]) : __('farmer.kpis.rain.no_heavy');

        $rows = [];
        $items = [];
        foreach ($days->values() as $i => $d) {
            $label = (string) ($d['label'] ?? '');
            $value = trim((string) ($d['condition'] ?? '').(! empty($d['rain']) ? ' · '.$d['rain'] : ''));
            $icon = $d['icon'] ?? null;
            if ($icon === 'rain' && ($d['rain_key'] ?? null) === 'none') {
                $icon = 'sun';
            }
            $rows[$label] = $value;
            $items[] = [
                'label' => $label,
                'value' => $value,
                'icon' => $icon ?: 'weather',
                'group' => $i < 7 ? 'this_week' : 'next_week',
                'less_certain' => $i >= 7,
            ];
        }

        return [
            'available' => true,
            'range' => $range,
            'days' => $days->count(),
            'count' => $rainy,
            'label' => __('farmer.kpis.rain.label', ['days' => $days->count()]),
            'of' => __('farmer.kpis.rain.of', ['days' => $days->count()]),
            'note' => $note,
            'link' => route('heat-map.index', ['range' => $range]),
            'rows' => $rows,
            'items' => $items,
        ];
    }

    // ------------------------------------------------------------ the figures about the farmer's place

    /**
     * The barangay's risk rating for this week, as the Barangay Risk card shows it.
     *
     * @param  array<string, mixed>  $place
     * @return array<string, mixed>|null
     */
    private function riskTile(array $place, CarbonImmutable $now): ?array
    {
        $risk = $place['risk'] ?? [];
        if (($risk['state'] ?? null) !== 'ok' || empty($risk['label'])) {
            return null;
        }

        return ['key' => 'risk', 'icon' => 'alert', 'href' => route('heat-map.index'), 'label' => __('farmer.kpis.risk.label'),
            'value' => (string) $risk['label'], 'unit' => null, 'note' => (string) ($risk['barangay'] ?? $place['barangay'] ?? ''),
            'detail' => self::riskDetail($risk, (string) ($place['barangay'] ?? ''))];
    }

    /**
     * The barangay risk summary panel. The risk tile and the Barangay Risk card (risk.blade.php) open the same one.
     *
     * @param  array<string, mixed>  $risk  the page's barangay risk card (FarmerDashboardService::riskStatus)
     * @return array<string, mixed>
     */
    public static function riskDetail(array $risk, string $barangay = ''): array
    {
        return [
            'title' => __('farmer.kpis.risk.label'),
            'badge' => ['tone' => (string) ($risk['tone'] ?? 'info'), 'label' => (string) ($risk['label'] ?? '')],
            'rows' => array_filter([
                __('farmer.kpis.detail.barangay') => (string) ($risk['barangay'] ?? $barangay),
                __('farmer.kpis.detail.risk_level') => (string) ($risk['label'] ?? ''),
            ], fn (string $v): bool => $v !== ''),
            'text' => (string) ($risk['meaning'] ?? ''),
            'progress' => null,
            'updated_at' => $risk['updated_at'] ?? null,
            'link' => route('heat-map.index'),
        ];
    }

    /**
     * Published advisories in effect today for the farmer's barangay or for all of Lian. Zero is a real count.
     *
     * @param  array<string, mixed>  $place
     * @return array<string, mixed>|null
     */
    private function advisoriesTile(array $place, CarbonImmutable $now): ?array
    {
        if (! SchemaCache::hasTable('planting_advisories')) {
            return null;
        }
        // The same list as the Advisories page, so the number matches the cards: the same advice is counted once.
        $rows = SampleData::without(PlantingAdvisory::query(), 'planting_advisories')->active()->latestRuns()->forBarangay($place['barangay'] ?? null)
            ->orderByDesc('updated_at')->orderByDesc('id')->get();
        $barangay = $place['barangay'] ?? null;
        $count = FarmerAdvisoryList::onePerKind(FarmerAdvisoryList::onePerAdvice(FarmerAdvisoryList::withoutRepeats($rows), $barangay), $barangay)->count();

        $note = $count > 0 ? __('farmer.kpis.advisories.note') : __('farmer.kpis.advisories.none');

        return ['key' => 'advisories', 'icon' => 'advisory', 'href' => route('planting-advisories.index'), 'label' => __('farmer.kpis.advisories.label'),
            'value' => (string) $count, 'unit' => null, 'note' => $note,
            'detail' => $this->detail(__('farmer.kpis.advisories.label'), [
                __('farmer.kpis.detail.in_effect') => (string) $count,
                __('farmer.kpis.detail.barangay') => (string) ($place['barangay'] ?? '') ?: __('farmer.place_default'),
            ], $note, link: route('planting-advisories.index'))];
    }

    /**
     * The highest temperature of the next 7 days in the saved forecast, and the day it falls on.
     *
     * @param  array<string, mixed>  $place
     * @return array<string, mixed>|null
     */
    private function hotTile(array $place, CarbonImmutable $now): ?array
    {
        $forecast = $place['forecast'] ?? [];
        $days = array_filter(array_slice((array) ($forecast['temperature'] ?? []), 0, 7), fn ($value): bool => $value !== null);
        if (($forecast['state'] ?? null) !== 'ok' || $days === []) {
            return null;
        }
        $hottest = max($days);
        $on = array_search($hottest, $days, true);

        $rows = [];
        $rowIcons = [];
        foreach ($days as $i => $temperature) {
            $label = (string) ($forecast['labels'][$i] ?? $i);
            $rows[$label] = (int) round((float) $temperature).'°C';
            // 2026-11-30 (owner): each day in the pop-up shows its weather (sunny, rainy, cloudy …), not a thermometer.
            if (! empty($forecast['icons'][$i])) {
                $rowIcons[$label] = (string) $forecast['icons'][$i];
            }
        }
        $detail = $this->detail(__('farmer.kpis.hot.label'), $rows, __('farmer.kpis.detail.hot_how'), link: route('farmer.dashboard').'#week');
        $detail['row_icons'] = $rowIcons;

        return ['key' => 'hot', 'icon' => 'temperature', 'href' => route('farmer.dashboard').'#week', 'label' => __('farmer.kpis.hot.label'),
            'value' => (string) (int) round((float) $hottest), 'unit' => '°C', 'note' => (string) ($forecast['labels'][$on] ?? ''),
            'detail' => $detail];
    }

    /**
     * Days left in the current rice season (wet: May to October; dry: November to April), and the day it ends.
     *
     * @param  array<string, mixed>  $place
     * @return array<string, mixed>|null
     */
    private function seasonTile(array $place, CarbonImmutable $now): ?array
    {
        $season = RiceSeason::window($now);
        $today = CarbonImmutable::parse($now->toDateString());
        $end = CarbonImmutable::parse($season['end']->toDateString());
        $days = (int) $today->diffInDays($end);

        $start = CarbonImmutable::parse($season['start']->toDateString());
        $total = (int) $start->diffInDays($end);
        $label = __('farmer.kpis.season.'.strtolower($season['season']));
        $long = fn (CarbonImmutable $d): string => $d->locale(app()->getLocale())->translatedFormat('M j, Y');

        return ['key' => 'season', 'phase' => 'season', 'icon' => 'calendar', 'href' => route('farmer.my-farm'),
            'label' => $label, 'value' => (string) $days, 'unit' => trans_choice('farmer.kpis.days', $days),
            'note' => __('farmer.kpis.season.ends', ['date' => $end->locale(app()->getLocale())->translatedFormat('M j')]),
            'detail' => $this->detail($label, [
                __('farmer.kpis.detail.season_start') => $long($start),
                __('farmer.kpis.detail.season_end') => $long($end),
                __('farmer.kpis.detail.days_left') => $days.' '.trans_choice('farmer.kpis.days', $days),
            ], __('farmer.kpis.detail.season_how'), $total > 0 ? max(0, min(100, (int) round(($total - $days) / $total * 100))) : null,
                link: route('farmer.my-farm'))];
    }

    /**
     * Lian's usual rice yield for this month, from past records.
     *
     * @param  array<string, mixed>  $place
     * @return array<string, mixed>|null
     */
    private function usualTile(array $place, CarbonImmutable $now): ?array
    {
        if ($place['usual_on_card'] ?? false) {
            return null;                                              // the same number is already on the yield card
        }
        $usual = $this->seasonYield->usual((int) $now->month);

        return $usual === null ? null : ['key' => 'usual', 'icon' => 'yield', 'href' => route('farmer.my-farm'), 'label' => __('farmer.kpis.usual.label'),
            'value' => number_format($usual, 2), 'unit' => 't/ha', 'note' => __('farmer.kpis.usual.note'),
            'detail' => $this->detail(__('farmer.kpis.usual.label'), [
                __('farmer.kpis.detail.yield_per_ha') => number_format($usual, 2).' t/ha',
                __('farmer.kpis.detail.month') => $now->locale(app()->getLocale())->translatedFormat('F'),
            ], __('farmer.kpis.usual.note'), link: route('farmer.my-farm'))];
    }

    /**
     * This season's estimate, the usual Lian yield for this month and the farmer's last recorded harvest, in t/ha.
     *
     * @param  array<string, mixed>  $harvest
     * @return array<string, mixed> state: ok | nodata
     */
    private function compare(User $user, ?Farm $onlyFarm, array $harvest, CarbonImmutable $now): array
    {
        $estimate = ($harvest['state'] ?? null) === 'ok' && is_numeric($harvest['yield'] ?? null) ? round((float) $harvest['yield'], 2) : null;
        $usual = is_numeric($harvest['usual'] ?? null) ? (float) $harvest['usual'] : $this->seasonYield->usual((int) $now->month);

        $last = null;
        $latestPlan = null;
        if (SchemaCache::hasColumn('farmer_planting_schedules', 'actual_yield')) {
            $record = $this->plans($user, $onlyFarm)->where('actual_yield', '>', 0)->orderByDesc('planting_date')->orderByDesc('id')->first();
            $last = $record ? round((float) $record->actual_yield, 2) : null;
            $latestPlan = $record ?: $this->plans($user, $onlyFarm)->whereNotNull('planting_date')->latest('planting_date')->first();
        }

        // When the imported barangay/season benchmark exists, use it for the three-way comparison. The legacy
        // municipality/month comparison remains the fallback for old plans without a farm or matching benchmark.
        $historical = $this->benchmark->forPlan($latestPlan, $onlyFarm);
        if ($historical?->average_yield_t_per_hectare !== null) {
            $benchmark = round((float) $historical->average_yield_t_per_hectare, 2);
            $bars = array_filter([
                'predicted' => $estimate,
                'actual' => $last,
                'historical' => $benchmark,
            ], fn (?float $value): bool => $value !== null && $value > 0);
            if (count($bars) >= 2) {
                $area = $onlyFarm?->knownHectares() ?? ($latestPlan?->farm_area_hectares !== null ? (float) $latestPlan->farm_area_hectares : null);
                $totals = collect($bars)->map(fn (float $value): ?float => $area !== null ? round($value * $area, 2) : null)->all();
                $deviations = collect($bars)->map(fn (float $value): ?float => $benchmark > 0 ? round(($value - $benchmark) / $benchmark * 100, 1) : null)->all();
                $statuses = collect($deviations)->map(fn (?float $value): ?string => $value === null ? null : ($value > 10 ? 'above' : ($value < -10 ? 'below' : 'near')))->all();

                return [
                    'state' => 'ok', 'keys' => array_keys($bars),
                    'labels' => array_map(fn (string $key): string => __('farmer.kpis.compare.'.$key), array_keys($bars)),
                    'values' => array_values($bars), 'totals' => array_values($totals), 'deviations' => array_values($deviations), 'statuses' => array_values($statuses),
                    'benchmark' => $benchmark, 'financial_status' => null,
                ];
            }
        }

        $bars = array_filter([
            'estimate' => $estimate,
            'usual' => $usual !== null ? round($usual, 2) : null,
            'last' => $last,
        ], fn (?float $value): bool => $value !== null && $value > 0);
        if (count($bars) < 2) {
            return ['state' => 'nodata'];
        }

        return [
            'state' => 'ok',
            'keys' => array_keys($bars),
            'labels' => array_map(fn (string $key): string => __('farmer.kpis.compare.'.$key), array_keys($bars)),
            'values' => array_values($bars),
        ];
    }

    /** "1.5", "2", "0.25": hectares without trailing zeros. */
    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2), '0'), '.') ?: '0';
    }
}
