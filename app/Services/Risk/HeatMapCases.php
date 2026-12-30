<?php

namespace App\Services\Risk;

use App\Models\FarmerPlantingSchedule;
use App\Models\Scopes\HideDeletedUsers;
use App\Models\TyphoonSafetyResponse;
use App\Models\User;
use App\Services\Reports\HarvestLosses;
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
 * The Heat Map's Cases layer: how many recorded cases each barangay has, darker red = more.
 *
 * A case is one recorded event, counted once:
 *  - harvest: a harvest whose actual yield is below its predicted yield;
 *  - help: a farmer whose answer to one typhoon check-in is "Needs Help" (one answer per farmer per typhoon).
 * Forecasts, advisories and risk ratings are not cases. Demo-seeder records are left out (RecordProvenance) and only
 * their number is reported to MAO.
 *
 * Farmers get a barangay's total only: no counts by type and no names leave the server for them.
 */
final class HeatMapCases
{
    public const KEY = 'cases';

    public const HARVEST = 'harvest';

    public const HELP = 'help';

    public const TYPES = [self::HARVEST, self::HELP];

    /** current = this rice season (the default), previous = the season before it, all = every record. */
    public const PERIODS = ['current', 'previous', 'all'];

    /** level => [lowest count, highest count or null, colour]: neutral for zero, then light to dark red. */
    public const SCALE = [
        'cases_0' => [0, 0, '#dfe5e1'],
        'cases_1' => [1, 2, '#fcbba1'],
        'cases_2' => [3, 5, '#fb6a4a'],
        'cases_3' => [6, 9, '#cb181d'],
        'cases_4' => [10, null, '#67000d'],
    ];

    private const TIMEZONE = 'Asia/Manila';

    public static function periodKey(mixed $period): string
    {
        return is_string($period) && in_array($period, self::PERIODS, true) ? $period : (self::includesSamples() ? 'all' : 'current');
    }

    /**
     * For a presentation (ICLIMATE_SAMPLE_CASES=true, off by default): the seeded sample harvests and App\Support\SampleCases
     * count as cases, and the map and the loss table say "Includes sample data". The owner allowed it on the live site for the
     * thesis defense (2026-12-30); turn it off before the MAO uses the system for real.
     */
    public static function includesSamples(): bool
    {
        return SampleCases::enabled();
    }

    public static function levelFor(int $count): string
    {
        foreach (self::SCALE as $level => [$from, $to]) {
            if ($count >= $from && ($to === null || $count <= $to)) {
                return $level;
            }
        }

        return 'cases_0';
    }

    /** @return array<string, string> level => colour */
    public static function colors(): array
    {
        return array_map(fn (array $step): string => $step[2], self::SCALE);
    }

    /**
     * The layer in the shape of a HeatMapPanel range, so the page and heat-map.js treat it like the other layers.
     *
     * @return array<string, mixed>
     */
    public function layer(?User $viewer, string $period, string $locale): array
    {
        $period = self::periodKey($period);
        $window = $this->window($period);
        $mao = $viewer?->isMao() === true;
        [$events, $unplaced] = $this->events($window);
        $samples = $this->demoCount($window) + $this->sampleEvents($window)->count();
        $byBarangay = $events->groupBy('barangay');
        $labels = $this->labels($locale);

        $barangays = [];
        foreach (LianBarangays::all() as $name) {
            $own = $byBarangay->get($name, collect());
            $total = $own->count();
            $level = self::levelFor($total);
            $barangays[$name] = [
                'barangay' => $name,
                'name' => HeatMapPanel::displayName($name),
                'level' => $level,
                'label' => $labels[$level],
                'total' => $total,
                'text' => trans_choice('farmer.heat_map.cases.count', $total, ['count' => $total], $locale),
            ] + ($mao ? ['by_type' => $this->byType($own)] : []);
        }

        return [
            'range' => self::KEY,
            'layer' => true,
            'days' => 0,
            'state' => 'ok',
            'updated_at' => null,
            'delayed' => false,
            'title' => trans('farmer.heat_map.cases.title', [], $locale),
            'counts' => ['nodata' => 0],
            'count_lines' => [],
            'outlook' => [],
            'labels' => $labels,
            'source' => trans('farmer.heat_map.cases.'.(self::includesSamples() && $samples > 0 ? 'samples' : 'source'), [], $locale),
            'period' => $period,
            'period_label' => $this->periodLabel($period, $window, $locale),
            'total' => $events->whereIn('barangay', array_keys($barangays))->count(),
            'barangays' => $barangays,
            'includes_samples' => self::includesSamples() && $samples > 0,
        ] + ($mao ? [
            'by_type' => $this->byType($events->whereNotNull('barangay')),
            'unplaced' => $unplaced,
            'demo' => self::includesSamples() ? 0 : $samples,   // left out of the counts
        ] : []);
    }

    /**
     * One barangay's case records with farmer names. MAO only, and only for barangays the MAO user is viewing
     * (MaoScope); anyone else gets null.
     *
     * @return list<array{type: string, farmer: string, date: ?string, actual: ?float, predicted: ?float, event: ?string}>|null
     */
    public function records(?User $viewer, string $barangay, string $period): ?array
    {
        if ($viewer?->isMao() !== true) {
            return null;
        }
        $scope = MaoScope::barangays($viewer);
        if ($scope !== null && ! in_array($barangay, array_map(fn (string $name): ?string => LianBarangays::canonicalName($name), $scope), true)) {
            return null;
        }
        [$events] = $this->events($this->window(self::periodKey($period)));

        return $events->where('barangay', $barangay)->sortByDesc('date')
            ->map(fn (array $event): array => collect($event)->except('barangay')->all())->values()->all();
    }

    /** @return array{season: string, start: CarbonImmutable, end: CarbonImmutable}|null null = every record */
    private function window(string $period): ?array
    {
        if ($period === 'all') {
            return null;
        }
        $current = RiceSeason::window(CarbonImmutable::now(self::TIMEZONE));

        return $period === 'previous' ? RiceSeason::window($current['start']->subDay()) : $current;
    }

    /**
     * Every case in the period, each once, under its official barangay name.
     *
     * @return array{0: Collection<int, array<string, mixed>>, 1: int} cases with a barangay, and how many have none
     */
    private function events(?array $window): array
    {
        $events = $this->harvests($window)->concat($this->helpAnswers($window))->concat($this->sampleEvents($window));

        return [$events->whereNotNull('barangay')->values(), $events->whereNull('barangay')->count()];
    }

    /** Presentation cases (SampleCases): nothing unless they are switched on. */
    private function sampleEvents(?array $window): Collection
    {
        $event = fn (array $case, string $type): array => [
            'type' => $type, 'barangay' => $case['barangay'], 'farmer' => $case['farmer'], 'date' => $case['date']->toDateString(),
            'actual' => $case['actual'] ?? null, 'predicted' => $case['expected'] ?? null, 'event' => $type === self::HELP ? 'Sample typhoon' : null,
        ];

        return SampleCases::harvests()->map(fn (array $case): array => $event($case, self::HARVEST))
            ->concat(SampleCases::helpAnswers()->map(fn (array $case): array => $event($case, self::HELP)))
            ->when($window, fn (Collection $set) => $set->whereBetween('date', [$window['start']->toDateString(), $window['end']->toDateString()]))->values();
    }

    private function harvests(?array $window): Collection
    {
        if (! $this->canCountHarvests()) {
            return collect();
        }

        return (self::includesSamples() ? $this->belowExpected($window) : RecordProvenance::withoutDemoHarvests($this->belowExpected($window)))
            ->with(['farmer:id,name', 'farm:id,barangay'])
            ->orderBy('id')->get()
            // The same harvest entered twice is one case.
            ->unique(fn (FarmerPlantingSchedule $plan): string => HarvestLosses::duplicateKey($plan))
            ->map(fn (FarmerPlantingSchedule $plan): array => [
                'type' => self::HARVEST,
                'barangay' => LianBarangays::canonicalName($plan->barangay) ?? LianBarangays::canonicalName($plan->farm?->barangay),
                'farmer' => (string) ($plan->farmer?->name ?? ''),
                'date' => $plan->harvested_on?->toDateString(),
                'actual' => (float) $plan->actual_yield,
                'predicted' => (float) $plan->predicted_yield,
                'event' => null,
            ])->toBase()->values();
    }

    private function helpAnswers(?array $window): Collection
    {
        if (! SchemaCache::hasTable('typhoon_safety_responses')) {
            return collect();
        }

        return (self::includesSamples() ? $this->needsHelp($window) : $this->withoutDemoAnswers($this->needsHelp($window)))
            ->with(['farmer' => fn ($q) => $q->withoutGlobalScope(HideDeletedUsers::class), 'farmer.farmerProfile'])   // a deleted account's past case still counts
            ->orderBy('id')->get()
            ->unique(fn (TyphoonSafetyResponse $answer): string => $answer->user_id.'|'.$answer->event_key)
            ->map(fn (TyphoonSafetyResponse $answer): array => [
                'type' => self::HELP,
                'barangay' => LianBarangays::canonicalName($answer->farmer?->farmerProfile?->barangay) ?? LianBarangays::canonicalName($answer->farmer?->barangay),
                'farmer' => (string) ($answer->farmer?->name ?? ''),
                'date' => $answer->responded_at?->copy()->timezone(self::TIMEZONE)->toDateString(),
                'actual' => null,
                'predicted' => null,
                'event' => $answer->event_title,
            ])->toBase()->values();
    }

    /** Demo-seeder records of the period that would otherwise have been counted. */
    private function demoCount(?array $window): int
    {
        $harvests = $this->canCountHarvests()
            ? $this->belowExpected($window)->count() - RecordProvenance::withoutDemoHarvests($this->belowExpected($window))->count() : 0;
        $answers = SchemaCache::hasTable('typhoon_safety_responses')
            ? $this->needsHelp($window)->count() - $this->withoutDemoAnswers($this->needsHelp($window))->count() : 0;

        return $harvests + $answers;
    }

    private function canCountHarvests(): bool
    {
        return SchemaCache::hasColumn('farmer_planting_schedules', 'actual_yield')
            && SchemaCache::hasColumn('farmer_planting_schedules', 'predicted_yield');
    }

    /** @return Builder<FarmerPlantingSchedule> */
    private function belowExpected(?array $window): Builder
    {
        return HarvestLosses::query()
            ->when($window, fn (Builder $q) => $q->whereDate('harvested_on', '>=', $window['start']->toDateString())
                ->whereDate('harvested_on', '<=', $window['end']->toDateString()));
    }

    /** @return Builder<TyphoonSafetyResponse> */
    private function needsHelp(?array $window): Builder
    {
        $timezone = (string) config('app.timezone');

        return TyphoonSafetyResponse::query()->where('status', TyphoonSafetyResponse::STATUS_NEEDS_HELP)
            ->when($window, fn (Builder $q) => $q->whereBetween('responded_at', [
                $window['start']->shiftTimezone(self::TIMEZONE)->timezone($timezone), $window['end']->shiftTimezone(self::TIMEZONE)->timezone($timezone),
            ]));
    }

    private function withoutDemoAnswers(Builder $query): Builder
    {
        return $query->whereDoesntHave('farmer', fn (Builder $q) => $q->withoutGlobalScope(HideDeletedUsers::class)->where('email', 'like', '%@'.RecordProvenance::DEMO_EMAIL_DOMAIN));
    }

    /** @return array<string, int> */
    private function byType(Collection $events): array
    {
        return collect(self::TYPES)->mapWithKeys(fn (string $type): array => [$type => $events->where('type', $type)->count()])->all();
    }

    /** @return array<string, string> level => "3–5 cases" */
    private function labels(string $locale): array
    {
        return collect(self::SCALE)->map(fn (array $step): string => match (true) {
            $step[0] === 0 => trans('farmer.heat_map.cases.zero', [], $locale),
            $step[1] === null => trans('farmer.heat_map.cases.or_more', ['from' => $step[0]], $locale),
            default => trans('farmer.heat_map.cases.between', ['from' => $step[0], 'to' => $step[1]], $locale),
        })->all();
    }

    private function periodLabel(string $period, ?array $window, string $locale): string
    {
        if ($window === null) {
            return trans('farmer.heat_map.cases.all_records', [], $locale);
        }
        $month = fn (CarbonImmutable $date): string => $date->locale($locale)->translatedFormat('M Y');

        return trans('farmer.heat_map.cases.season.'.strtolower($window['season']), [
            'from' => $month($window['start']), 'to' => $month($window['end']),
        ], $locale);
    }
}
