<?php

namespace Tests\Feature\Sqa20261207;

use App\Jobs\RunYieldPredictionRequest;
use App\Models\Farm;
use App\Models\FarmerProfile;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Services\Prediction\RiceYieldPredictionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * TC-MYP-005 (2026-12-07): a requested rice-yield estimate is a queued job (no longer run inside the web process after
 * the response with app()->terminating). A queue worker runs it, and the request is shown as queued, then running, then
 * done. The worker run here is the real `queue:work` command on the database queue.
 */
class YieldRequestQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Production settings: the analytics queue on the database connection, the gate on (the labelled baseline answers).
        config(['services.farming_ai.queue_connection' => 'database', 'services.farming_ai.queue' => 'analytics', 'queue.default' => 'database',
            'prediction.rice_yield.gate' => 'withhold', 'prediction.rice_yield.accuracy_verified' => false, 'prediction.rice_yield.lian_held_out' => null]);
        $this->mock(RiceYieldPredictionService::class, fn ($mock) => $mock->shouldNotReceive('predictForUser'));
    }

    /** @return array{0: User, 1: Farm} */
    private function farmerWithFarm(): array
    {
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now(), 'preferred_language' => 'en']);
        FarmerProfile::create(['user_id' => $farmer->id, 'full_name' => $farmer->name, 'barangay' => 'Balibago']);
        $farm = Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Queue Field', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated',
            'farm_size_hectares' => 2.0, 'farm_size_method' => Farm::SIZE_EXACT, 'is_primary' => true, 'verification_status' => Farm::VERIFICATION_APPROVED]);

        return [$farmer, $farm];
    }

    public function test_the_page_puts_the_estimate_on_the_analytics_queue(): void
    {
        Queue::fake();
        [$farmer, $farm] = $this->farmerWithFarm();

        $this->actingAs($farmer)->post(route('analysis.yield.store'), ['farm_id' => $farm->id, 'season' => 'Wet'])->assertRedirect(route('analysis.yield'));

        $request = YieldPredictionRequest::query()->where('user_id', $farmer->id)->sole();
        Queue::assertPushedOn('analytics', RunYieldPredictionRequest::class, fn (RunYieldPredictionRequest $job): bool => $job->requestId === $request->id && $job->connection === 'database');
        $this->assertSame(YieldPredictionRequest::QUEUED, $request->fresh()->status);   // nothing ran inside the web request
    }

    public function test_a_queue_worker_takes_the_request_from_queued_through_running_to_done(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        $this->actingAs($farmer)->post(route('analysis.yield.store'), ['farm_id' => $farm->id, 'season' => 'Wet']);
        $request = YieldPredictionRequest::query()->where('user_id', $farmer->id)->sole();

        // 1. queued: the job waits in the jobs table; the page and the status check say so
        $this->assertSame(1, DB::table('jobs')->where('queue', 'analytics')->where('payload', 'like', '%RunYieldPredictionRequest%')->count());
        $this->assertSame(YieldPredictionRequest::QUEUED, $request->fresh()->status);
        $this->actingAs($farmer)->getJson(route('analysis.yield.status', $request))->assertOk()->assertJsonPath('status', 'requested');
        $this->actingAs($farmer)->get(route('analysis.yield'))->assertOk()->assertSee('Waiting in line: your estimate will start shortly.');

        // 2. running: the job marks the request processing when it starts (seen on the page as "Working out ...")
        $seen = [];
        YieldPredictionRequest::saved(function (YieldPredictionRequest $saved) use (&$seen, $request): void {
            if ($saved->id === $request->id && $saved->wasChanged('status')) {
                $seen[] = $saved->status;
            }
        });

        // 3. the real worker runs the job (the farm's own preparation jobs, queued when the test farm was saved, are left out)
        DB::table('jobs')->where('payload', 'not like', '%RunYieldPredictionRequest%')->delete();
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'analytics', '--once' => true, '--stop-when-empty' => true]));

        $this->assertSame([YieldPredictionRequest::PROCESSING, YieldPredictionRequest::DONE], $seen);
        $this->assertSame(YieldPredictionRequest::DONE, $request->fresh()->status);
        $this->assertSame(0, DB::table('jobs')->where('payload', 'like', '%RunYieldPredictionRequest%')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->actingAs($farmer)->getJson(route('analysis.yield.status', $request))->assertOk()->assertJsonPath('status', 'completed');
    }

    public function test_a_running_request_shows_its_own_stage(): void
    {
        [$farmer, $farm] = $this->farmerWithFarm();
        YieldPredictionRequest::create(['user_id' => $farmer->id, 'farm_id' => $farm->id, 'scope' => YieldPredictionRequest::SCOPE_FARM, 'barangay' => 'Balibago',
            'season' => 'Wet', 'farm_type' => 'Irrigated', 'area_hectares' => 2.0, 'target_month' => YieldPredictionRequest::targetMonthFor('Wet')->toDateString(),
            'status' => YieldPredictionRequest::PROCESSING]);

        $html = $this->actingAs($farmer)->get(route('analysis.yield'))->assertOk()->getContent();
        preg_match_all('/data-yield-stage>([^<]*)</', $html, $stages);   // the stage lines (the live script's label list holds every stage word)

        $this->assertNotEmpty($stages[1]);
        $this->assertSame(['Working out your estimate now…'], array_values(array_unique($stages[1])));
    }

    public function test_the_job_no_longer_runs_inside_the_web_process(): void
    {
        $source = (string) file_get_contents(app_path('Jobs/RunYieldPredictionRequest.php'));

        $this->assertStringNotContainsString('terminating(', $source);
        $this->assertStringNotContainsString('dispatchSync', $source);
    }
}
