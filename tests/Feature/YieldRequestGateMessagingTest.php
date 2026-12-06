<?php
namespace Tests\Feature;
use App\Models\{User,YieldPredictionRequest};
use App\Services\Prediction\{RiceYieldPredictionService,SeasonYield,YieldModelGate};
use App\Jobs\RunYieldPredictionRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class YieldRequestGateMessagingTest extends TestCase
{
    use RefreshDatabase;
    /**
     * A model estimate the gate withholds is not reported as a service outage. Since the adviser-approved baseline
     * fallback (2026-12-06) the request gets the labelled baseline estimate instead of an "unverified" error.
     */
    public function test_withheld_result_falls_back_to_the_labelled_baseline_instead_of_a_service_outage(): void
    {
        config(['prediction.rice_yield.accuracy_verified' => true, 'prediction.rice_yield.lian_held_out' => ['model' => ['mae' => 0.10, 'rmse' => 0.2, 'r2' => 0.5]]]);   // a model that passed, whose input this time is outside its checked range
        $u=User::factory()->farmer()->create();
        $r=YieldPredictionRequest::create(['user_id'=>$u->id,'scope'=>'farm','season'=>'Wet','farm_type'=>'Rainfed','area_hectares'=>1,'target_month'=>now()->startOfMonth(),'status'=>'queued']);
        $model=\Mockery::mock(RiceYieldPredictionService::class);
        $model->shouldReceive('predictForUser')->once()->andReturn(['success'=>false,'availability'=>'withheld','predicted_yield'=>null,'unavailable_reason'=>YieldModelGate::REASON]);
        (new RunYieldPredictionRequest($r->id))->handle($model,app(SeasonYield::class));
        $this->assertNull($r->fresh()->error);
        $this->assertSame(YieldPredictionRequest::DONE,$r->fresh()->status);
        $this->assertTrue($r->fresh()->isBaseline());
        $this->assertNotNull($r->fresh()->predicted_yield);
    }
}
