<?php

namespace Tests\Feature\TestCaseDoc;

use App\Jobs\RunYieldPredictionRequest;
use App\Models\ClimateRecord;
use App\Models\Farm;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Section17NonFunctionalTest extends TestCase
{
    use RefreshDatabase;

    public function test_TC_PER_004(): void
    {
        Http::fake([
            '*' => Http::response([
                'predicted_yield_t_ha' => 4.2,
                'confidence_interval' => ['low' => 3.5, 'high' => 4.9],
                'model' => 'rice_yield_model_v2',
                'reasons' => [],
            ], 200),
        ]);
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);
        $farm = Farm::create(['user_id' => $farmer->id, 'farm_name' => 'Perf Farm', 'barangay' => 'Balibago', 'farm_type' => 'Irrigated', 'farm_size_hectares' => 2.0]);

        $t0 = microtime(true);
        for ($i = 0; $i < 10; $i++) {
            $req = YieldPredictionRequest::create([
                'user_id' => $farmer->id,
                'farm_id' => $farm->id,
                'scope' => 'farm',
                'barangay' => 'Balibago',
                'season' => 'Dry',
                'farm_type' => 'Irrigated',
                'area_hectares' => 2.0,
                'target_month' => YieldPredictionRequest::targetMonthFor('Dry')->toDateString(),
                'status' => YieldPredictionRequest::QUEUED,
            ]);
            app()->call([new RunYieldPredictionRequest($req->id), 'handle']);
        }
        $elapsed = microtime(true) - $t0;
        $this->assertLessThan(30.0, $elapsed);
    }

    public function test_TC_PER_005(): void
    {
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'Answer from Climora AI.']]]], 200)]);
        $farmer = User::factory()->farmer()->create(['status' => User::STATUS_APPROVED, 'barangay' => 'Balibago', 'privacy_agreed_at' => now()]);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $total = 0.0;
        for ($i = 0; $i < 20; $i++) {
            $t0 = microtime(true);
            $this->actingAs($farmer)->postJson(route('ai-chat.message'), ['question' => "How to manage rice water {$i}?"])->assertOk();
            $total += (microtime(true) - $t0);
        }
        $avg = $total / 20.0;
        $this->assertLessThan(10.0, $avg);
    }

    public function test_TC_PER_006(): void
    {
        $mao = User::factory()->maoHead()->create(['status' => User::STATUS_ACTIVE, 'privacy_agreed_at' => now()]);
        $now = now()->toDateTimeString();
        $rows = [];
        for ($i = 0; $i < 10000; $i++) {
            $rows[] = [
                'record_date' => now()->subDays($i)->toDateString(),
                'rainfall' => 10.0,
                'temperature' => 28.0,
                'humidity' => 80.0,
                'wind_speed' => 10.0,
                'season' => 'Dry',
                'source' => 'PAGASA',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (count($rows) === 500) {
                ClimateRecord::insert($rows);
                $rows = [];
            }
        }
        $t0 = microtime(true);
        $this->actingAs($mao)->get(route('climate-records.index'))->assertOk();
        $elapsed = microtime(true) - $t0;
        $this->assertLessThan(3.0, $elapsed);
    }
}
