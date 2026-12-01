<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class VerifyYieldModelCommandTest extends TestCase
{
    public function test_verify_yield_model_writes_pending_report_for_empty_template_without_changing_flags(): void
    {
        $reportPath = storage_path('app/test-verification-report-pending.md');
        @unlink($reportPath);

        $gateBefore = config('prediction.rice_yield.gate');
        $verifiedBefore = config('prediction.rice_yield.accuracy_verified');

        $this->artisan('iclimate:verify-yield-model', [
            '--report' => $reportPath,
        ])->assertExitCode(0);

        $this->assertFileExists($reportPath);
        $report = File::get($reportPath);
        $this->assertStringContainsString('PENDING', $report);
        $this->assertStringContainsString('12–258 ha', $report);
        $this->assertStringContainsString('extrapolations', $report);
        $this->assertSame($gateBefore, config('prediction.rice_yield.gate'));
        $this->assertSame($verifiedBefore, config('prediction.rice_yield.accuracy_verified'));

        @unlink($reportPath);
    }

    public function test_verify_yield_model_evaluates_observations_computes_metrics_and_excludes_demo_sources(): void
    {
        $obsPath = storage_path('app/test-independent-observations.csv');
        $protocolPath = storage_path('app/test-evaluation-protocol.json');
        $reportPath = storage_path('app/test-verification-report-eval.md');

        File::put($obsPath, implode("\n", [
            'season,barangay,farm_type,area_ha,actual_t_ha,source',
            'WS 2025,Prenza,Irrigated,25.0,4.15,mao_harvest_log',
            'DS 2025-26,Malaruhatan,Rainfed,18.0,4.10,mao_harvest_log',
            'WS 2025,Demo,Irrigated,1.5,9.50,demo_seed',
            '',
        ]));

        File::put($protocolPath, json_encode([
            'evaluation' => [
                'exclude_sources' => ['demo_seed', 'derived_allocation', 'model_output'],
                'pass_thresholds' => [
                    'min_observations' => 2,
                    'max_mae_t_ha' => 0.5,
                    'max_rmse_t_ha' => 0.65,
                    'min_r2' => -100.0,
                ],
            ],
        ], JSON_PRETTY_PRINT));

        $this->artisan('iclimate:verify-yield-model', [
            '--observations' => $obsPath,
            '--protocol' => $protocolPath,
            '--report' => $reportPath,
        ])->assertExitCode(0);

        $report = File::get($reportPath);
        $this->assertStringContainsString('**Result:** **PASS**', $report);
        $this->assertStringContainsString('2 valid, 1 skipped', $report);
        $this->assertStringContainsString('RMSE', $report);
        $this->assertStringContainsString('MAE', $report);
        $this->assertStringContainsString('R²', $report);
        $this->assertStringNotContainsString('demo_seed', $report);

        @unlink($obsPath);
        @unlink($protocolPath);
        @unlink($reportPath);
    }
}
