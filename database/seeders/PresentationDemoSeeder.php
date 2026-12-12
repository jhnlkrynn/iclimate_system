<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Farm;
use App\Models\FarmerAccountReview;
use App\Models\FarmerPlantingSchedule;
use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\FeedReaction;
use App\Models\FieldReport;
use App\Models\MaoActivity;
use App\Models\User;
use App\Support\LianBarangays;
use App\Support\RecordProvenance;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Presentation demo activity for the retained @iclimate.test farmer accounts (docs/testing/50-farmer-accounts.pdf).
 *
 * Adds operational activity only: extra farms, past and current planting seasons, MAO field reports and activities,
 * announcements, community feed posts with comments and reactions, notifications and account-review history.
 *
 * It never writes evaluation data (usability survey, farmer survey ratings, forecast / yield / advisory feedback,
 * AI chats) and never touches official datasets (rice_productions, historical_rice_productions, climate records).
 * Planting rows carry the demo_seed marker, so App\Support\RecordProvenance keeps them out of model-accuracy evidence
 * and MAO yield analytics. Season yields follow the official MAO planting summary (area-weighted averages).
 *
 * Every row it creates is listed in storage/app/demo/presentation-ids.json; remove() deletes exactly those rows.
 */
class PresentationDemoSeeder extends Seeder
{
    private const MANIFEST = 'demo/presentation-ids.json';

    private const MARKER = RecordProvenance::DEMO_MARKER;

    /** Display names replacing generated placeholder names on MAO staff accounts (email => name). */
    private const STAFF_NAMES = [
        'milo33@example.net' => 'Ma. Teresa Villanueva',
        'crooks.nathanael@example.com' => 'Ronaldo C. Castillo',
    ];

    private array $created = [];

    private array $renamed = [];

    private Carbon $today;

    /** @var Collection<int, User> */
    private Collection $farmers;

    /** @var Collection<int, User> */
    private Collection $staff;

    public function run(): array
    {
        if (is_file(Storage::disk('local')->path(self::MANIFEST))) {
            throw new \RuntimeException('Presentation demo data is already loaded. Run demo:presentation --remove first.');
        }

        mt_srand(20261210);
        $this->today = Carbon::now('Asia/Manila')->startOfDay();
        $this->farmers = User::query()->where('role', User::ROLE_FARMER)->where('email', 'like', '%@'.RecordProvenance::DEMO_EMAIL_DOMAIN)->orderBy('id')->get();
        $this->staff = User::query()->whereIn('role', [User::ROLE_MAO, 'MAO Personnel'])->where('status', User::STATUS_ACTIVE)
            ->where('email', 'not like', '%@iclimate.local')->orderBy('id')->get();
        if ($this->farmers->isEmpty() || $this->staff->isEmpty()) {
            throw new \RuntimeException('Needs the @iclimate.test farmer accounts and at least one active MAO account.');
        }

        try {
            DB::transaction(function (): void {
                $this->renameStaff();
                $farms = $this->extraFarms();
                $this->plantings($farms);
                $this->accountReviews();
                $this->fieldReports();
                $this->maoActivities();
                $announcements = $this->announcements();
                $this->feed();
                $this->notifications($announcements);
            });
        } catch (\Throwable $e) {
            $this->created = [];
            throw $e;
        }

        Storage::disk('local')->put(self::MANIFEST, json_encode([
            'generated_at' => Carbon::now('Asia/Manila')->toIso8601String(),
            'renamed_staff' => $this->renamed,
            'rows' => $this->created,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return array_map('count', $this->created);
    }

    /** Deletes exactly the rows listed in the manifest and restores renamed staff. */
    public static function remove(): array
    {
        $path = Storage::disk('local')->path(self::MANIFEST);
        if (! is_file($path)) {
            throw new \RuntimeException('No presentation demo manifest found; nothing to remove.');
        }
        $manifest = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $counts = [];
        DB::transaction(function () use ($manifest, &$counts): void {
            // Children before parents.
            foreach (['notifications', 'feed_reactions', 'feed_comments', 'feed_posts', 'announcements', 'mao_activities',
                'field_reports', 'farmer_account_reviews', 'farmer_planting_schedules', 'farms'] as $table) {
                $ids = array_values(array_filter(array_map('intval', $manifest['rows'][$table] ?? [])));
                $counts[$table] = $ids === [] ? 0 : DB::table($table)->whereIn('id', $ids)->delete();
            }
            foreach ($manifest['rows']['feed_posts_archived'] ?? [] as $id) {
                DB::table('feed_posts')->where('id', $id)->update(['archived_at' => null]);
            }
            foreach ($manifest['renamed_staff'] ?? [] as $id => $name) {
                DB::table('users')->where('id', $id)->update(['name' => $name]);
            }
            foreach ($manifest['rows']['announcements_removed'] ?? [] as $row) {
                DB::table('announcements')->insertOrIgnore($row);
            }
        });
        @unlink($path);

        return $counts;
    }

    private function track(string $table, int $id): void
    {
        $this->created[$table][] = $id;
    }

    private function pick(array $items): mixed
    {
        return $items[mt_rand(0, count($items) - 1)];
    }

    private function between(Carbon $from, Carbon $to): Carbon
    {
        $days = max(0, $from->diffInDays($to));

        return $from->copy()->addDays(mt_rand(0, (int) $days))->setTime(mt_rand(7, 17), mt_rand(0, 59));
    }

    private function mao(): User
    {
        return $this->staff[mt_rand(0, $this->staff->count() - 1)];
    }

    private function renameStaff(): void
    {
        foreach (self::STAFF_NAMES as $email => $name) {
            $user = User::query()->where('email', $email)->first();
            if ($user && $user->name !== $name) {
                $this->renamed[$user->id] = $user->name;
                DB::table('users')->where('id', $user->id)->update(['name' => $name]);
                \App\Auth\CachedEloquentUserProvider::forget($user->id);
            }
        }
    }

    // ---------------------------------------------------------------- farms and plantings

    /** A second parcel for some farmers: most approved, a few still waiting for MAO verification. */
    private function extraFarms(): Collection
    {
        $picked = $this->farmers->filter(fn (User $u) => $u->id % 5 === 1)->values();
        foreach ($picked as $i => $user) {
            $first = Farm::query()->where('user_id', $user->id)->orderBy('id')->first();
            if (! $first) {
                continue;
            }
            $pending = $i % 4 === 3;
            $created = $pending ? $this->between($this->today->copy()->subDays(12), $this->today->copy()->subDay())
                : $this->between(Carbon::create(2024, 1, 10, 0, 0, 0, 'Asia/Manila'), Carbon::create(2025, 3, 30, 0, 0, 0, 'Asia/Manila'));
            $farm = new Farm;
            $farm->forceFill([
                'user_id' => $user->id, 'farm_name' => 'Farm 2', 'barangay' => $first->barangay,
                'location_description' => 'Second parcel near the irrigation canal, '.$first->barangay.', Lian, Batangas',
                'location_method' => Farm::LOCATION_BARANGAY,
                'farm_size_hectares' => round(mt_rand(40, 160) / 100, 2), 'farm_size_method' => Farm::SIZE_EXACT, 'farm_size_unit' => Farm::UNIT_HECTARES,
                'farm_type' => $pending || $i % 2 === 0 ? 'Irrigated' : 'Rainfed', 'is_primary' => false,
                'verification_status' => $pending ? Farm::VERIFICATION_PENDING : Farm::VERIFICATION_APPROVED,
                'verified_by' => $pending ? null : $this->mao()->id, 'verified_at' => $pending ? null : $created->copy()->addDays(mt_rand(1, 6)),
            ]);
            $farm->created_at = $created;
            $farm->updated_at = $created;
            $farm->save();
            $this->track('farms', $farm->id);
        }

        return Farm::query()->whereIn('user_id', $this->farmers->pluck('id'))->whereNull('archived_at')
            ->where('verification_status', Farm::VERIFICATION_APPROVED)->orderBy('id')->get();
    }

    /** Official area-weighted season yields (t/ha) from the MAO planting summary. */
    private function seasonYields(): array
    {
        $rows = array_map('str_getcsv', file(base_path('database/seeders/data/mao-planting-summary-2020-2025.csv'), FILE_IGNORE_NEW_LINES));
        $header = array_shift($rows);
        $sum = [];
        foreach ($rows as $row) {
            if (count($row) !== count($header)) {
                continue;
            }
            $r = array_combine($header, $row);
            $sum[$r['season_label']]['area'] = ($sum[$r['season_label']]['area'] ?? 0) + (float) $r['area_ha'];
            $sum[$r['season_label']]['prod'] = ($sum[$r['season_label']]['prod'] ?? 0) + (float) $r['production_t'];
        }

        return array_map(fn ($s) => $s['prod'] / max(.01, $s['area']), $sum);
    }

    private function plantings(Collection $farms): void
    {
        $official = $this->seasonYields();
        $seasons = [
            // label, season, planting window start, end, base yield (t/ha), remark
            ['WS 2023', 'Wet', '2023-05-20', '2023-07-15', $official['WS 2023'], null],
            ['DS 2023-24', 'Dry', '2023-10-25', '2023-12-15', $official['DS 2023-24'], null],
            ['WS 2024', 'Wet', '2024-05-20', '2024-07-10', $official['WS 2024'], 'Typhoon Kristine (October 2024) flooded the field before harvest; lodging and grain losses.'],
            ['DS 2024-25', 'Dry', '2024-10-28', '2024-12-15', $official['DS 2024-25'], null],
            ['WS 2025', 'Wet', '2025-05-20', '2025-07-15', $official['WS 2025'], null],
            ['DS 2025-26', 'Dry', '2025-10-25', '2025-12-15', $official['DS 2024-25'], null],
            ['WS 2026', 'Wet', '2026-05-20', '2026-07-10', $official['WS 2025'], null],
        ];
        $irrigated = [216 => 'NSIC Rc 222 (Tubigan 18)', 213 => 'NSIC Rc 216 (Tubigan 17)', 311 => 'NSIC Rc 402 (Tubigan 36)',
            331 => 'NSIC Rc 442 (Tubigan 40)', 364 => 'NSIC Rc 506 (Tubigan 41)', 207 => 'Mestiso 20 (NSIC Rc 204H, hybrid)'];
        $rainfed = [350 => 'NSIC Rc 480 (GSR 8)', 409 => 'NSIC Rc 596 (Sahod Ulan 34)', 436 => 'NSIC Rc 650 (Sahod Ulan 36)', 213 => 'NSIC Rc 216 (Tubigan 17)'];
        $varietyIds = DB::table('rice_varieties')->whereIn('id', array_keys($irrigated + $rainfed))->pluck('maturity_typical', 'id');
        $sideNotes = ['Rats seen at tillering; joined the barangay baiting.', 'Stem borer deadhearts at 40 days; sprayed once after MAO visit.',
            'Water was short for two weeks at booting.', 'Some lodging after strong winds.', 'Golden kuhol in the seedbed; handpicked.',
            'Good tillering; no major problem.', 'Applied organic fertilizer from the municipal program.', 'Hired a combine harvester.'];

        foreach ($farms as $farm) {
            $user = $this->farmers->firstWhere('id', $farm->user_id);
            $existing = FarmerPlantingSchedule::query()->where('farm_id', $farm->id)->orderBy('planting_date')->get();
            $isIrrigated = ($farm->farm_type ?: 'Rainfed') === 'Irrigated';
            $pool = $isIrrigated ? $irrigated : $rainfed;
            $variety = array_keys($pool)[($farm->id * 7) % count($pool)];
            $factor = .88 + (($user->id * 13 + $farm->id) % 27) / 100;
            $directSeeded = $user->id % 4 === 0;

            if ($existing->isEmpty()) {
                $start = (int) ($farm->id % 3);              // some farmers joined later: start at WS 2023, DS 2023-24 or WS 2024
                $farmSince = $farm->created_at ? Carbon::parse($farm->created_at) : null;
                foreach (array_slice($seasons, $start) as [$label, $season, $from, $to, $base, $remark]) {
                    if ($season === 'Dry' && ! $isIrrigated && mt_rand(1, 100) > 40) {
                        continue;                            // most rainfed farms skip the dry season
                    }
                    $plant = $this->between(Carbon::parse($from, 'Asia/Manila'), Carbon::parse($to, 'Asia/Manila'))->startOfDay();
                    if ($farmSince && ! $farm->is_primary && $plant->lt($farmSince)) {
                        continue;
                    }
                    $thisVariety = mt_rand(1, 100) <= 20 ? array_keys($pool)[mt_rand(0, count($pool) - 1)] : $variety;
                    $maturity = (int) ($varietyIds[$thisVariety] ?? 112);
                    $expected = $plant->copy()->addDays($maturity);
                    $roll = mt_rand(1, 100);         // ~80% on time (within the 3-day tolerance), the rest early or late
                    $offset = match (true) {
                        $remark !== null => -mt_rand(5, 12),
                        $roll <= 80 => mt_rand(-3, 3),
                        $roll <= 88 => -mt_rand(5, 9),
                        default => mt_rand(5, 10),
                    };
                    $harvest = $expected->copy()->addDays($offset);
                    if ($harvest->gte($this->today)) {
                        continue;
                    }
                    $yield = $base * $factor * ($isIrrigated ? 1.06 : .93) * (mt_rand(94, 106) / 100);
                    $yield = round(max(1.2, min(6.8, $yield)), 2);
                    $reason = match (true) {
                        $remark !== null => 'typhoon',
                        $offset < -3 => 'matured_early',
                        $offset > 3 => $this->pick(['labor_machinery', 'flooding', 'market_timing']),
                        default => null,
                    };
                    $this->saveSchedule($user, $farm, $plant, $expected, $harvest, $season, $thisVariety, $pool[$thisVariety], $directSeeded, [
                        'actual_yield' => $yield,
                        'predicted_yield' => round($yield * (mt_rand(91, 109) / 100), 2),
                        'prediction_confidence' => mt_rand(78, 89),
                        'progress_status' => 'Harvested',
                        'harvest_timing_reason' => $reason,
                        'note' => $label.'. '.($remark ?? $this->pick($sideNotes)),
                    ]);
                }
            }

            // Current dry season (DS 2026-27): planted, growing, or about to be planted.
            $hasCurrent = $existing->contains(fn ($s) => Carbon::parse($s->planting_date)->gte(Carbon::create(2026, 10, 1)));
            if ($hasCurrent || (! $isIrrigated && mt_rand(1, 100) > 45)) {
                continue;
            }
            $planned = mt_rand(1, 100) <= 18;
            $plant = $planned
                ? $this->between($this->today->copy()->addDays(5), $this->today->copy()->addDays(30))->startOfDay()
                : $this->between(Carbon::create(2026, 10, 20, 0, 0, 0, 'Asia/Manila'), $this->today->copy()->subDays(4))->startOfDay();
            $maturity = (int) ($varietyIds[$variety] ?? 112);
            $this->saveSchedule($user, $farm, $plant, $plant->copy()->addDays($maturity), null, 'Dry', $variety, $pool[$variety], $directSeeded, [
                'progress_status' => 'Planted',
                'note' => 'DS 2026-27. '.($planned ? 'Planned planting; land preparation ongoing.' : 'Crop is growing; follow the MAO fertilizer schedule.'),
            ]);
        }
    }

    private function saveSchedule(User $user, Farm $farm, Carbon $plant, Carbon $expected, ?Carbon $harvest, string $season, int $varietyId,
        string $varietyName, bool $directSeeded, array $extra): void
    {
        $schedule = new FarmerPlantingSchedule;
        $schedule->forceFill([
            'user_id' => $user->id, 'farm_id' => $farm->id, 'planting_date' => $plant->toDateString(),
            'scheduled_harvest_date' => $expected->toDateString(), 'harvest_month' => $expected->copy()->startOfMonth()->toDateString(),
            'season' => $season, 'farm_type' => $farm->farm_type ?: 'Rainfed', 'barangay' => $farm->barangay,
            'farm_area_hectares' => round((float) $farm->farm_size_hectares, 2),
            'rice_variety_id' => $varietyId,
            'crop_establishment' => $directSeeded ? 'Direct Wet Seeded' : 'Transplanted',
            'date_basis' => $directSeeded ? 'sowing' : 'transplanting',
            'seedling_age_days' => $directSeeded ? null : mt_rand(18, 25),
            'notes' => '['.self::MARKER.'] '.$extra['note'].' Variety: '.$varietyName.'. '
                .($directSeeded ? 'Direct wet seeded.' : 'Transplanted.').' Complete fertilizer at 14 days; urea at 30 and 45 days.',
            'progress_status' => $extra['progress_status'],
            'actual_yield' => $extra['actual_yield'] ?? null,
            'harvested_on' => $harvest?->toDateString(),
            'harvest_timing_reason' => $extra['harvest_timing_reason'] ?? null,
            'predicted_yield' => $extra['predicted_yield'] ?? null,
            'prediction_confidence' => $extra['prediction_confidence'] ?? null,
            'prediction_source' => $harvest ? self::MARKER : null,
            'created_by' => $user->id, 'updated_by' => $user->id,
        ]);
        $schedule->created_at = $plant->copy()->subDays(mt_rand(1, 10))->setTime(mt_rand(6, 19), mt_rand(0, 59));
        $schedule->updated_at = $harvest ? $harvest->copy()->addDays(mt_rand(0, 3))->setTime(mt_rand(6, 19), 0) : $schedule->created_at;
        $schedule->save();
        $this->track('farmer_planting_schedules', $schedule->id);
    }

    // ---------------------------------------------------------------- MAO / staff work

    private function accountReviews(): void
    {
        foreach ($this->farmers as $farmer) {
            if (DB::table('farmer_account_reviews')->where('user_id', $farmer->id)->exists()) {
                continue;
            }
            $at = Carbon::parse($farmer->created_at ?? '2026-06-01')->addHours(mt_rand(3, 60));
            $review = FarmerAccountReview::query()->create([
                'user_id' => $farmer->id, 'reviewer_id' => $this->mao()->id, 'revision' => 1,
                'decision' => User::STATUS_APPROVED, 'reason_key' => null, 'reason' => null,
                'application' => $farmer->only(['name', 'email', 'barangay', 'contact_number']),
                'created_at' => $at->lt($this->today) ? $at : $this->today->copy()->subDay(),
            ]);
            $this->track('farmer_account_reviews', $review->id);
        }
    }

    private function fieldReports(): void
    {
        $templates = [
            'Pest/Disease' => [
                ['Stem borer damage in transplanted fields', 'Farmers reported deadhearts and whiteheads on about 15% of hills. MAO technician confirmed yellow stem borer; light traps and timely spraying advised.'],
                ['Rat infestation along the paddy dikes', 'Cut tillers and active burrows on several farms. Synchronized baiting scheduled with the barangay farmers.'],
                ['Golden apple snail in newly transplanted fields', 'Missing hills after transplanting. Farmers advised to handpick, keep water shallow for two weeks, and use duck herding where possible.'],
                ['Bacterial leaf blight after continuous rain', 'Yellowing leaf tips and wavy lesions seen on susceptible varieties. Advised to avoid excess nitrogen and drain fields where possible.'],
                ['Brown planthopper hopperburn patches', 'Circular patches of dried plants near the canal. Monitoring traps set up; farmers told not to spray pyrethroids.'],
            ],
            'Flooding' => [
                ['Fields submerged after heavy rain', 'Low-lying parcels were under water for two days after the monsoon rains. Damage assessment done with the barangay officials.'],
                ['Clogged drainage canal floods farms', 'Water could not drain from the farms beside the canal. Barangay requested a declogging work order.'],
            ],
            'Drought/Water Shortage' => [
                ['Irrigation water not reaching the farms at the end of the canal', 'Farms at the tail end got water only twice this month. Rotational irrigation schedule agreed with the irrigators association.'],
                ['Cracked soil during dry spell', 'No rain for 18 days; rainfed farms show leaf rolling. Farmers advised to delay fertilizer until moisture returns.'],
            ],
            'Damaged Crops' => [
                ['Lodging after strong winds', 'Strong winds flattened rice near maturity. Farmers advised to harvest early where grains are already mature.'],
                ['Crop damage from stray carabaos', 'Several plots were trampled. Barangay reminded owners to tether animals away from the farms.'],
            ],
            'Other' => [
                ['Request for combine harvester schedule', 'Farmers requested the municipal combine harvester for the coming harvest. Schedule posted at the barangay hall.'],
                ['Farm road impassable for hauling palay', 'The farm road is muddy and trucks cannot enter. Referred to the municipal engineering office.'],
            ],
        ];
        $barangays = array_values(LianBarangays::all());
        $farmerBarangays = $this->farmers->groupBy('barangay');
        for ($i = 0; $i < 30; $i++) {
            $type = $this->pick(['Pest/Disease', 'Pest/Disease', 'Pest/Disease', 'Flooding', 'Drought/Water Shortage', 'Damaged Crops', 'Other']);
            [$title, $description] = $this->pick($templates[$type]);
            $barangay = $i < 22 && $farmerBarangays->isNotEmpty() ? (string) $farmerBarangays->keys()->random() : $this->pick($barangays);
            // A third of the reports came in during the last month, so the MAO has open work to show.
            $created = $i % 3 === 0
                ? $this->between($this->today->copy()->subDays(30), $this->today->copy()->subDay())
                : $this->between(Carbon::create(2026, 6, 15, 0, 0, 0, 'Asia/Manila'), $this->today->copy()->subDays(31));
            $age = $created->diffInDays($this->today);
            $status = match (true) {
                $age > 45 => mt_rand(1, 100) <= 90 ? FieldReport::STATUS_RESOLVED : FieldReport::STATUS_VERIFIED,
                $age > 10 => $this->pick([FieldReport::STATUS_VERIFIED, FieldReport::STATUS_VERIFIED, FieldReport::STATUS_RESOLVED]),
                default => $this->pick([FieldReport::STATUS_PENDING, FieldReport::STATUS_PENDING, FieldReport::STATUS_VERIFIED]),
            };
            $reporter = optional($farmerBarangays->get($barangay))->random();
            $report = new FieldReport;
            $report->forceFill([
                'title' => $title, 'barangay' => $barangay, 'issue_type' => $type, 'description' => $description, 'status' => $status,
                'reported_by' => $reporter?->id ?? $this->mao()->id,
                'assigned_to' => $status === FieldReport::STATUS_PENDING && mt_rand(0, 1) ? null : $this->mao()->id,
                'resolved_at' => $status === FieldReport::STATUS_RESOLVED ? $created->copy()->addDays(mt_rand(3, 20)) : null,
            ]);
            $report->created_at = $created;
            $report->updated_at = $report->resolved_at ?? $created;
            $report->save();
            $this->track('field_reports', $report->id);
        }
    }

    private function maoActivities(): void
    {
        $items = [
            ['Seed Distribution', 'Distribution of certified inbred seeds (RCEF) for the dry season', 'Two bags per hectare for registered farmers. Bring a valid ID and RSBSA number.'],
            ['Training', 'Palay Check System training', 'Season-long training on the key checks from land preparation to harvest.'],
            ['Training', 'Integrated pest management field school', 'Weekly sessions in the farmers\' field; identifying pests and natural enemies.'],
            ['Field Visit', 'Stem borer and rat damage monitoring', 'Field visit with the barangay agricultural worker to assess damage.'],
            ['Field Visit', 'Farm verification visits', 'Checking newly registered farms and parcel boundaries.'],
            ['Meeting', 'Barangay farmers\' meeting on the cropping calendar', 'Agree on the synchronized planting window for the dry season.'],
            ['Meeting', 'Irrigators association coordination meeting', 'Rotation of irrigation water for the tail-end farms.'],
            ['Planting Event', 'Hybrid rice techno-demo planting', 'Demonstration plot for hybrid and inbred varieties side by side.'],
            ['Harvesting', 'Techno-demo harvest festival', 'Crop cut and yield comparison of the demonstration varieties.'],
            ['Other', 'Synchronized rat baiting campaign', 'All farmers in the barangay bait on the same day for better control.'],
            ['Other', 'Soil sampling for fertilizer recommendation', 'Free soil testing; bring 1 kg composite sample per farm.'],
        ];
        $barangays = array_values(LianBarangays::all());
        for ($i = 0; $i < 36; $i++) {
            [$type, $title, $notes] = $this->pick($items);
            $start = $this->between(Carbon::create(2026, 5, 1, 0, 0, 0, 'Asia/Manila'), $this->today->copy()->addDays(45))->startOfDay();
            $staff = $this->mao();
            $activity = new MaoActivity;
            $activity->forceFill([
                'user_id' => $staff->id, 'activity_type' => $type, 'barangay' => $this->pick($barangays),
                'starts_on' => $start->toDateString(), 'ends_on' => $type === 'Training' ? $start->copy()->addDays(mt_rand(0, 2))->toDateString() : $start->toDateString(),
                'title' => $title, 'notes' => $notes, 'created_by' => $staff->id, 'updated_by' => $staff->id,
            ]);
            $activity->created_at = $start->copy()->subDays(mt_rand(3, 14))->min($this->today);
            $activity->updated_at = $activity->created_at;
            $activity->save();
            $this->track('mao_activities', $activity->id);
        }
    }

    /** Replaces placeholder (lorem ipsum) announcements with realistic ones. */
    private function announcements(): Collection
    {
        $lorem = DB::table('announcements')->get()->filter(fn ($a) => preg_match('/^(Incidunt|Nobis|Vel|Lorem|Quia|Sed|Et|Ut)\b/i', (string) $a->title));
        foreach ($lorem as $row) {
            $this->created['announcements_removed'][] = (array) $row;
            DB::table('announcements')->where('id', $row->id)->delete();
        }
        $items = [
            ['Seed Distribution', 'Certified seed distribution for the dry season', 'Registered farmers may claim certified inbred seeds at the Municipal Agriculture Office from 8:00 AM to 4:00 PM. Bring your RSBSA number and a valid ID.', '2026-10-12'],
            ['Fertilizer Distribution', 'Fertilizer support for rice farmers', 'Urea and complete fertilizer will be given to registered rice farmers per barangay schedule. Please check the schedule posted at your barangay hall.', '2026-11-05'],
            ['Training', 'Palay Check training starts next week', 'A season-long Palay Check training will be held every Wednesday at the Municipal Hall. Slots are limited to 30 farmers.', '2026-10-28'],
            ['Event', 'Synchronized rat baiting this Saturday', 'All farmers are asked to bait their fields on the same day. Bait will be given at the barangay hall on Friday afternoon.', '2026-11-18'],
            ['News', 'Update your RSBSA registration', 'Farmers who changed farm area or address should update their RSBSA record at the MAO to stay eligible for programs.', '2026-09-15'],
            ['Training', 'Free soil testing for farmers', 'Bring 1 kg of soil from your farm to the MAO. Results and fertilizer advice will be ready in two weeks.', '2026-08-20'],
            ['News', 'Typhoon season reminder', 'Harvest mature crops early when a typhoon warning is raised. Secure your palay and farm tools, and follow barangay advisories.', '2026-07-22'],
            ['Event', 'Field day at the rice techno-demo farm', 'Come and see how the new varieties performed this season. Snacks will be served. Venue: techno-demo farm in Malaruhatan.', '2026-12-03'],
            ['News', 'Crop insurance enrollment is open', 'Enroll your rice farm in crop insurance before planting for the dry season. Forms are available at the MAO.', '2026-10-05'],
            ['News', 'Dry season planting window', 'The recommended planting window for this dry season is from late October to mid-December. Plant together with your neighbors to reduce pest damage.', '2026-10-15'],
        ];
        $out = collect();
        foreach ($items as [$category, $title, $content, $date]) {
            $at = Carbon::parse($date, 'Asia/Manila')->setTime(mt_rand(8, 16), mt_rand(0, 59));
            $announcement = new Announcement;
            $announcement->forceFill(['title' => $title, 'content' => $content, 'category' => $category, 'posted_by' => $this->mao()->id, 'status' => 'Published']);
            $announcement->created_at = $at;
            $announcement->updated_at = $at;
            $announcement->save();
            $this->track('announcements', $announcement->id);
            $out->push($announcement);
        }

        return $out;
    }

    private function feed(): void
    {
        $junk = DB::table('feed_posts')->whereNull('archived_at')->whereIn('title', ['flood', 'rainfall', 'typhoon ahead', 'Test'])->pluck('id');
        foreach ($junk as $id) {
            DB::table('feed_posts')->where('id', $id)->update(['archived_at' => now()]);
            $this->created['feed_posts_archived'][] = $id;
        }
        $posts = [
            ['Program', 'Seed distribution schedule per barangay', 'Seeds will be released per barangay this week. Balibago and Binubusan on Monday, Bungahan and Kapito on Tuesday, the rest on Wednesday.', '2026-10-13', true],
            ['Training', 'Palay Check training: Week 3 topic', 'This week we will talk about proper water management and when to apply urea. See you at the Municipal Hall, 9:00 AM.', '2026-11-11', true],
            ['Advisory', 'Watch out for stem borer', 'We received reports of stem borer damage in several barangays. Check your fields for deadhearts and report to the MAO.', null, false],
            ['Activity', 'Photos from the techno-demo field day', 'Thank you to the farmers who joined the field day! The hybrid plots reached around 6 t/ha this season.', '2026-12-03', true],
            ['Update', 'Combine harvester schedule', 'The municipal combine harvester is available for booking. Please list your name and farm size with your barangay agricultural worker.', null, false],
            ['Announcement', 'Office hours during the holidays', 'The Municipal Agriculture Office will be closed on December 24, 25, 30 and 31. For emergencies, contact your barangay officials.', null, false],
            ['Advisory', 'Heavy rain expected this weekend', 'Prepare your drainage canals and delay fertilizer application until the rain stops.', null, false],
            ['Program', 'Crop insurance enrollment', 'Enroll your farm before planting. Insurance covers losses from typhoons, floods, drought and pests.', null, false],
            ['Training', 'Integrated pest management field school', 'Join the field school every Friday in Malaruhatan. Learn to identify friendly insects that eat pests.', '2026-11-20', true],
            ['Activity', 'Synchronized rat baiting', 'Thank you for joining the rat baiting campaign! Farmers in five barangays baited on the same day.', '2026-11-21', true],
            ['Update', 'Soil test results are ready', 'Farmers who submitted soil samples in August can now claim their results and fertilizer advice at the MAO.', null, false],
            ['Advisory', 'Plant within the recommended window', 'For this dry season, plant from late October to mid-December so your crop avoids the hottest months at flowering.', null, false],
        ];
        $comments = ['Salamat po sa update!', 'Saan po pwede kumuha ng binhi?', 'Pupunta po kami sa Miyerkules.', 'Thank you MAO!', 'Meron din po sa amin, sa may sapa.',
            'Ilang sako po bawat ektarya?', 'Very helpful po ito.', 'Kailan po ang susunod na training?', 'Sumali po ako, maganda ang turo.',
            'Pwede po ba isama ang anak ko?', 'Nakita ko na po ang resulta, salamat.', 'Sana po ay may libreng abono ulit.', 'Noted po.',
            'Ok po, maghahanda na kami.', 'Ang ganda po ng ani sa demo farm!'];
        $types = ['Like', 'Like', 'Like', 'Helpful', 'Helpful', 'Love', 'Care', 'Wow'];
        foreach ($posts as [$category, $title, $body, $eventDate, $calendar]) {
            $staff = $this->mao();
            $at = $eventDate ? Carbon::parse($eventDate, 'Asia/Manila')->subDays(mt_rand(2, 8))->setTime(mt_rand(8, 16), mt_rand(0, 59))
                : $this->between(Carbon::create(2026, 8, 1, 0, 0, 0, 'Asia/Manila'), $this->today->copy()->subDay());
            $post = new FeedPost;
            $post->forceFill(['user_id' => $staff->id, 'title' => $title, 'body' => $body, 'category' => $category, 'visibility' => 'All Users',
                'event_date' => $eventDate ? Carbon::parse($eventDate, 'Asia/Manila')->setTime(9, 0) : null, 'show_on_calendar' => $calendar]);
            $post->created_at = $at;
            $post->updated_at = $at;
            $post->save();
            $this->track('feed_posts', $post->id);

            foreach ($this->farmers->shuffle()->take(mt_rand(1, 6)) as $farmer) {
                $comment = new FeedComment;
                $comment->forceFill(['feed_post_id' => $post->id, 'user_id' => $farmer->id, 'body' => $this->pick($comments)]);
                $comment->created_at = $at->copy()->addMinutes(mt_rand(20, 4000))->min($this->today);
                $comment->updated_at = $comment->created_at;
                $comment->save();
                $this->track('feed_comments', $comment->id);
            }
            foreach ($this->farmers->shuffle()->take(mt_rand(8, 30)) as $farmer) {
                $reaction = new FeedReaction;
                $reaction->forceFill(['feed_post_id' => $post->id, 'user_id' => $farmer->id, 'type' => $this->pick($types)]);
                $reaction->created_at = $at->copy()->addMinutes(mt_rand(5, 6000))->min($this->today);
                $reaction->updated_at = $reaction->created_at;
                $reaction->save();
                $this->track('feed_reactions', $reaction->id);
            }
        }
    }

    /** Announcement and farm-verification notices, inserted directly so no live broadcast is sent for old notices. */
    private function notifications(Collection $announcements): void
    {
        $rows = [];
        foreach ($this->farmers as $farmer) {
            foreach ($announcements->sortByDesc('created_at')->take(4) as $announcement) {
                $read = mt_rand(1, 100) <= 65;
                $at = Carbon::parse($announcement->created_at)->addMinutes(mt_rand(1, 30));
                $rows[] = ['user_id' => $farmer->id, 'title' => 'New announcement: '.$announcement->title, 'message' => mb_strimwidth($announcement->content, 0, 180, '...'),
                    'type' => 'Announcement', 'category' => null, 'is_read' => $read, 'read_at' => $read ? $at->copy()->addHours(mt_rand(1, 48)) : null,
                    'deduplication_key' => 'presentation-demo:announcement:'.$announcement->id.':'.$farmer->id, 'created_at' => $at, 'updated_at' => $at];
            }
        }
        foreach (Farm::query()->whereIn('id', $this->created['farms'] ?? [])->where('verification_status', Farm::VERIFICATION_APPROVED)->get() as $farm) {
            $rows[] = ['user_id' => $farm->user_id, 'title' => 'Farm verified', 'message' => 'The Municipal Agriculture Office verified your farm "'.$farm->farm_name.'".',
                'type' => 'Announcement', 'category' => 'farm_verification', 'is_read' => true, 'read_at' => Carbon::parse($farm->verified_at)->addDay(),
                'deduplication_key' => 'presentation-demo:farm:'.$farm->id, 'created_at' => $farm->verified_at, 'updated_at' => $farm->verified_at];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('notifications')->insert($chunk);
        }
        $this->created['notifications'] = DB::table('notifications')->where('deduplication_key', 'like', 'presentation-demo:%')->pluck('id')->all();
    }
}
