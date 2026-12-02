<?php

namespace App\Console\Commands;

use App\Support\PythonRuntime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Evaluates the deployed rice-yield model against independent MAO observations
 * and writes docs/model/verification-report.md.
 *
 * This command is strictly read-only with respect to model artifacts and
 * environment flags: it never changes ICLIMATE_YIELD_GATE or
 * ICLIMATE_YIELD_ACCURACY_VERIFIED.
 */
class VerifyYieldModel extends Command
{
    protected $signature = 'iclimate:verify-yield-model
        {--observations=research/independent_yield_observations.csv : Independent MAO yield observations CSV}
        {--protocol=research/evaluation_protocol.json : Evaluation protocol JSON}
        {--report=docs/model/verification-report.md : Output markdown report path}
        {--model=storage/models/rice_yield_model_final.pkl : Deployed model artifact to evaluate}
        {--climate=database/data/Ambulong Monthly Data.csv : Climate fallback series CSV}
        {--strict : Return non-zero exit code when status is PENDING}
        {--json : Output raw JSON evaluation result}';

    protected $description = 'Verify the deployed rice-yield model against independent MAO observations without altering model artifacts or accuracy flags.';

    public function handle(): int
    {
        $python = PythonRuntime::executable();
        $script = base_path('python_scripts/verify_yield_model.py');

        if (! $python || ! is_file($script)) {
            $this->error('The configured Python runtime or verify_yield_model.py script is unavailable.');

            return self::FAILURE;
        }

        $obsPath = $this->resolvePath((string) $this->option('observations'));
        $protocolPath = $this->resolvePath((string) $this->option('protocol'));
        $reportPath = $this->resolvePath((string) $this->option('report'));
        $modelPath = $this->resolvePath((string) $this->option('model'));
        $climatePath = $this->resolvePath((string) $this->option('climate'));

        $process = new Process([
            $python,
            $script,
            '--model', $modelPath,
            '--observations', $obsPath,
            '--protocol', $protocolPath,
            '--climate', $climatePath,
        ], base_path(), PythonRuntime::environment($python));

        $exitCode = $process->run();
        $rawOutput = trim($process->getOutput());
        $result = json_decode($rawOutput, true);

        if ($exitCode !== 0 || ! is_array($result)) {
            $message = is_array($result) ? ($result['message'] ?? 'Verification failed.') : (trim($process->getErrorOutput()) ?: 'Verification runner failed.');
            $this->error($message);

            return self::FAILURE;
        }

        $markdown = $this->renderReport($result, (string) $this->option('observations'), (string) $this->option('protocol'));
        File::ensureDirectoryExists(dirname($reportPath));
        File::put($reportPath, $markdown);

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $status = (string) ($result['status'] ?? 'UNKNOWN');
            $count = (int) ($result['observation_count'] ?? 0);
            $this->info("Yield model verification status: {$status} ({$count} independent observations)");
            if (is_array($result['metrics'] ?? null)) {
                $m = $result['metrics'];
                $r2 = $m['r2'] !== null ? number_format((float) $m['r2'], 4) : 'N/A';
                $this->line(sprintf('Metrics: RMSE=%.4f t/ha | MAE=%.4f t/ha | R2=%s', (float) $m['rmse'], (float) $m['mae'], $r2));
            } else {
                $this->warn((string) ($result['message'] ?? 'No observations evaluated.'));
            }
            $this->line("Report written to: {$this->option('report')}");
            $this->line('Note: ICLIMATE_YIELD_GATE and ICLIMATE_YIELD_ACCURACY_VERIFIED were not modified.');
        }

        $status = (string) ($result['status'] ?? 'FAIL');
        if ($status === 'FAIL') {
            return self::FAILURE;
        }
        if ($status === 'PENDING' && $this->option('strict')) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * An absolute path is used as given; anything else is relative to the project. Absolute on every OS: "/…"
     * (Linux, macOS), "C:\…" or "C:/…" (Windows drive) and "\\server\…" (Windows network share). Before 2026-12-02 only
     * "/…" counted, so on Windows "C:\…" became "<project>\C:\…" and the command failed.
     */
    private function resolvePath(string $path): string
    {
        $absolute = preg_match('#^(?:[A-Za-z]:[\\\\/]|[\\\\/])#', $path) === 1;

        return $absolute ? $path : base_path($path);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function renderReport(array $result, string $observationsRel, string $protocolRel): string
    {
        $status = (string) ($result['status'] ?? 'UNKNOWN');
        $count = (int) ($result['observation_count'] ?? 0);
        $skipped = (int) ($result['skipped_count'] ?? 0);
        $model = is_array($result['model'] ?? null) ? $result['model'] : [];
        $metrics = is_array($result['metrics'] ?? null) ? $result['metrics'] : null;
        $thresholds = is_array($result['thresholds'] ?? null) ? $result['thresholds'] : [];
        $checks = is_array($result['checks'] ?? null) ? $result['checks'] : [];
        $predictions = is_array($result['predictions'] ?? null) ? $result['predictions'] : [];
        $smallAreaCount = (int) ($result['small_area_extrapolation_count'] ?? 0);

        $lines = [
            '# Rice-Yield Model Verification Report',
            '',
            '- **Generated at:** '.now('Asia/Manila')->toIso8601String(),
            '- **Result:** **'.$status.'**',
            '- **Model artifact:** `'.($model['path'] ?? 'storage/models/rice_yield_model_final.pkl').'`',
            '- **Model SHA-256:** `'.($model['sha256'] ?? 'unknown').'`',
            '- **Evaluation protocol:** `'.$protocolRel.'`',
            '- **Observations source:** `'.$observationsRel.'` ('.$count.' valid, '.$skipped.' skipped)',
            '- **Environment flags mutated:** None (`ICLIMATE_YIELD_GATE` and `ICLIMATE_YIELD_ACCURACY_VERIFIED` remain unchanged).',
            '',
            '## Summary & Metrics',
            '',
        ];

        if ($metrics === null) {
            $lines[] = '> **Status: PENDING** — '.($result['message'] ?? 'No independent observations supplied yet.');
            $lines[] = '';
            $lines[] = '### Protocol Pass Thresholds';
            $lines[] = '';
            $lines[] = '| Criterion | Threshold |';
            $lines[] = '|---|---|';
            $lines[] = '| Minimum observations | '.($thresholds['min_observations'] ?? 10).' |';
            $lines[] = '| Max MAE | '.($thresholds['max_mae_t_ha'] ?? 0.5).' t/ha |';
            $lines[] = '| Max RMSE | '.($thresholds['max_rmse_t_ha'] ?? 0.65).' t/ha |';
            $lines[] = '| Min R² | '.($thresholds['min_r2'] ?? 0.0).' |';
        } else {
            $r2Display = $metrics['r2'] !== null ? number_format((float) $metrics['r2'], 4) : 'N/A';
            $lines[] = '| Metric | Value |';
            $lines[] = '|---|---|';
            $lines[] = '| RMSE | '.number_format((float) $metrics['rmse'], 4).' t/ha |';
            $lines[] = '| MAE | '.number_format((float) $metrics['mae'], 4).' t/ha |';
            $lines[] = '| R² | '.$r2Display.' |';
            $lines[] = '';
            $lines[] = '### Protocol Threshold Checks';
            $lines[] = '';
            $lines[] = '| Check | Actual | Threshold | Result |';
            $lines[] = '|---|---|---|---|';
            foreach ($checks as $check) {
                $actual = $check['actual'] === null ? 'N/A' : (string) $check['actual'];
                $lines[] = '| '.$check['name'].' | '.$actual.' | '.$check['threshold'].' | '.($check['passed'] ? 'PASS' : 'FAIL').' |';
            }
        }

        $lines[] = '';
        $lines[] = '## Scope & Farm-Level Extrapolation Caveat';
        $lines[] = '';
        $lines[] = '- The deployed model (`rice_yield_model_final.pkl`) was trained on **municipal-level data (12–258 ha)**.';
        $lines[] = '- Individual farm-level (small-area) estimates fall outside this training area envelope and are therefore **extrapolations**.';
        if ($smallAreaCount > 0) {
            $lines[] = '- In this run, **'.$smallAreaCount.'** of '.$count.' observations had `area_ha` outside the 12–258 ha municipal training envelope.';
        }
        $lines[] = '- **Recommendation:** Even after municipal/seasonal accuracy verification passes and `ICLIMATE_YIELD_ACCURACY_VERIFIED` is reviewed by the project owner, keep a softer advisory note on farm-level estimates indicating that small-area farm outputs extrapolate from municipal-scale training data.';

        if ($predictions !== []) {
            $lines[] = '';
            $lines[] = '## Observation Predictions';
            $lines[] = '';
            $lines[] = '| Season | Barangay | Farm Type | Area (ha) | Actual (t/ha) | Predicted (t/ha) | Abs Error (t/ha) | Source |';
            $lines[] = '|---|---|---|---:|---:|---:|---:|---|';
            foreach ($predictions as $row) {
                $lines[] = sprintf(
                    '| %s | %s | %s | %.2f | %.2f | %.2f | %.2f | %s |',
                    $row['season'],
                    $row['barangay'],
                    $row['farm_type'],
                    (float) $row['area_ha'],
                    (float) $row['actual_t_ha'],
                    (float) $row['predicted_t_ha'],
                    (float) $row['abs_error_t_ha'],
                    $row['source']
                );
            }
        }

        $lines[] = '';

        return implode("\n", $lines);
    }
}
