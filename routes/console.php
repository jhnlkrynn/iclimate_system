<?php

use App\Models\ClimateRecord;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
Artisan::command('climate:import-ambulong {path : Full path to Ambulong Monthly Data CSV}', function (string $path): int {
    if (! is_file($path)) {
        $this->error("CSV file not found: {$path}");

        return self::FAILURE;
    }

    $handle = fopen($path, 'rb');
    if ($handle === false) {
        $this->error("Unable to open CSV file: {$path}");

        return self::FAILURE;
    }

    $header = fgetcsv($handle);
    if ($header === false) {
        fclose($handle);
        $this->error('CSV file is empty.');

        return self::FAILURE;
    }

    $header = array_map(fn ($value) => strtoupper(trim((string) $value)), $header);
    $required = ['YEAR', 'MONTH', 'RAINFALL', 'TMAX', 'TMIN', 'RH', 'WIND_SPEED'];
    $missing = array_values(array_diff($required, $header));

    if ($missing !== []) {
        fclose($handle);
        $this->error('Missing required CSV columns: '.implode(', ', $missing));

        return self::FAILURE;
    }

    $indexes = array_flip($header);
    $imported = 0;
    $skipped = 0;

    while (($row = fgetcsv($handle)) !== false) {
        try {
            $year = (int) trim((string) ($row[$indexes['YEAR']] ?? ''));
            $month = (int) trim((string) ($row[$indexes['MONTH']] ?? ''));

            if ($year < 1900 || $month < 1 || $month > 12) {
                $skipped++;

                continue;
            }

            $rainfall = (float) ($row[$indexes['RAINFALL']] ?? 0);
            $tmax = (float) ($row[$indexes['TMAX']] ?? 0);
            $tmin = (float) ($row[$indexes['TMIN']] ?? 0);
            $humidity = (float) ($row[$indexes['RH']] ?? 0);
            $windSpeed = (float) ($row[$indexes['WIND_SPEED']] ?? 0);
            $recordDate = sprintf('%04d-%02d-01', $year, $month);

            ClimateRecord::query()->updateOrCreate(
                [
                    'record_date' => $recordDate,
                    'source' => 'PAGASA Lian Monthly Data',
                ],
                [
                    'rainfall' => $rainfall,
                    'temperature' => round(($tmax + $tmin) / 2, 2),
                    'humidity' => $humidity,
                    'wind_speed' => $windSpeed,
                    'season' => ClimateRecord::seasonForMonth($month),
                ],
            );

            $imported++;
        } catch (Throwable $exception) {
            $skipped++;
            $this->warn('Skipped row: '.$exception->getMessage());
        }
    }

    fclose($handle);

    $this->info("Imported or updated {$imported} Ambulong monthly climate records.");
    if ($skipped > 0) {
        $this->warn("Skipped {$skipped} invalid rows.");
    }

    return self::SUCCESS;
})->purpose('Import Ambulong monthly climate CSV data into climate_records');

// One output file per scheduled command (storage/logs/automation-<command>.log). They used to share a single
// automation.log: on Windows a file that one command is appending to cannot be opened by another, so whenever
// two commands overlapped (the every-minute dashboard warm-up runs in the background) the second one failed
// with exit code 1 before it even started.
$automationLog = fn (string $command): string => storage_path('logs/automation-'.\Illuminate\Support\Str::after(\Illuminate\Support\Str::before($command, ' '), ':').'.log');

Schedule::command('iclimate:automation-run --force-weather')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->appendOutputTo($automationLog('iclimate:automation-run --force-weather'));

// Shared current weather for all 19 barangays (Heat Map, Advisories, Climora): one batched Open-Meteo request
// every 10 minutes, then the 19 risk ratings are made from that same weather (skipped when already rated). Queued
// (App\Jobs\RefreshLianBarangayWeather runs iclimate:refresh-barangay-weather on `php artisan queue:work`), the same
// job Climora queues when a reading is due, so no web request ever waits for the provider. Offset from the quarter
// hour (see the PAGASA note below). After a deployment run `php artisan iclimate:refresh-barangay-weather --force`.
Schedule::job(new \App\Jobs\RefreshLianBarangayWeather)
    ->name('iclimate:refresh-barangay-weather')
    ->cron('1,11,21,31,41,51 * * * *')
    ->withoutOverlapping(5);

// Prepares the expensive shared pages (MAO dashboard, IT overview, MAO Operations; ~25-100 Supabase round trips each)
// before anyone opens them. Each is rebuilt only when the data it reads changed (CacheScope) or it is about to expire,
// and never while another rebuild of it runs; a failed build keeps the last verified copy (PreparedDashboards).
Schedule::command('iclimate:warm-dashboards')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground()
    ->appendOutputTo($automationLog('iclimate:warm-dashboards'));

// Prepares System Health (17 checks), which only this command prepares. The dashboards are iclimate:warm-dashboards' job.
Schedule::command('iclimate:warm-dashboard-cache')
    ->everyTwoMinutes()
    ->withoutOverlapping(10)
    ->appendOutputTo($automationLog('iclimate:warm-dashboard-cache'));

// Keep the stored weather fresh so pages and the chatbot read it instantly instead of waiting on a provider.
Schedule::command('iclimate:refresh-weather-cache')
    ->everyThreeMinutes()
    ->withoutOverlapping(5)
    ->appendOutputTo($automationLog('iclimate:refresh-weather-cache'));

// PAGASA online advisories are only fetched by this command; without a
// schedule the stored ones expire (6h) and the Advisories page goes empty.
// Runs at :07/:22/:37/:52 rather than on the quarter hour: every run that failed with
// "Could not resolve host" started at :00/:15/:30/:45, when the weather, risk-map and
// warm-up jobs all start their own PHP processes at the same moment.
Schedule::command('iclimate:fetch-pagasa-advisories --force')
    ->cron('7,22,37,52 * * * *')
    ->withoutOverlapping()
    ->appendOutputTo($automationLog('iclimate:fetch-pagasa-advisories --force'));

// 2026-12-12: Filipino for PAGASA and MAO advisory text (each save also queues its own translation; this catches
// failed tries and anything saved while the AI service was down). Two minutes after each PAGASA fetch.
Schedule::command('iclimate:translate-advisories')
    ->cron('9,24,39,54 * * * *')
    ->withoutOverlapping()
    ->appendOutputTo($automationLog('iclimate:translate-advisories'));

Schedule::command('iclimate:refresh-lian-boundaries')
    ->daily()
    ->withoutOverlapping()
    ->appendOutputTo($automationLog('iclimate:refresh-lian-boundaries'));

// Reconciliation: re-rates the 19 barangays with the existing risk engine in case a rating after a weather
// refresh was missed (no extra provider request when that weather is current). Ratings carry their own time.
Schedule::command('iclimate:refresh-barangay-risk')
    ->cron('5,35 * * * *')
    ->withoutOverlapping()
    ->appendOutputTo($automationLog('iclimate:refresh-barangay-risk'));

Schedule::command('iclimate:refresh-flood-risk')
    ->cron('6,36 * * * *')
    ->withoutOverlapping()
    ->appendOutputTo($automationLog('iclimate:refresh-flood-risk'));

Schedule::command('iclimate:refresh-drought-risk')
    ->cron('5,35 * * * *')
    ->withoutOverlapping()
    ->appendOutputTo($automationLog('iclimate:refresh-drought-risk'));

// Closes prediction/report requests nothing finished in time and drops repeated refresh jobs, so the queue
// stays short even after the worker was stopped for a while.
Schedule::command('iclimate:clean-stale-queue')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->appendOutputTo($automationLog('iclimate:clean-stale-queue'));

Schedule::command('iclimate:process-datasets')
    ->dailyAt('01:30')
    ->withoutOverlapping()
    ->appendOutputTo($automationLog('iclimate:process-datasets'));

// Keeps the 12-month operational horizon of persisted monthly weather
// predictions warm (queues background generation only for months that are
// missing/stale) so the weather-predictions page and barangay risk map
// almost never have to fall back to computing a forecast inline.
Schedule::command('iclimate:refresh-predictions')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->appendOutputTo($automationLog('iclimate:refresh-predictions'));

// Right after the refresh has queued the monthly forecasts: wait for them, build anything still
// missing here in the CLI, warm the yield engine and mark the cache ready. Chat requests only
// ever READ what this prepared (see PredictionReadMode), so none of them trains a model.
Schedule::command('iclimate:warm-prediction-cache')
    ->dailyAt('02:15')
    ->withoutOverlapping(60)
    ->appendOutputTo($automationLog('iclimate:warm-prediction-cache'));

// Each farmer's expected rice yield (the Python model) is made here and stored, so the Farmer dashboard only reads it.
// Daily at 01:10: complete past months from the Open-Meteo historical archive, the last fallback for the rice-yield
// model's observed-month inputs (station file and MAO Climate Records come first). Before the 02:00 prediction refresh.
Schedule::command('iclimate:fetch-climate-archive')
    ->dailyAt('01:10')
    ->withoutOverlapping(30)
    ->appendOutputTo($automationLog('iclimate:fetch-climate-archive'));

// Every 3 hours at :40 (after the 02:15 forecast warm-up on the 02:40 run); a profile or schedule edit queues that
// farmer's estimate at once (PrepareFarmerYieldEstimate).
Schedule::command('iclimate:warm-farmer-yields')
    ->cron('40 2-23/3 * * *')
    ->withoutOverlapping(60)
    ->appendOutputTo($automationLog('iclimate:warm-farmer-yields'));

// Times of day in this file are Philippine time (config app.schedule_timezone), not UTC.
// Daily database backup (mysqldump for MySQL/MariaDB, pg_dump for PostgreSQL) during low activity (after the 01:30 dataset and
// 02:00 prediction jobs), followed by cleanup of backups past the retention window.
Schedule::command('iclimate:backup-database')
    ->dailyAt('03:15')
    ->withoutOverlapping()
    ->appendOutputTo($automationLog('iclimate:backup-database'));

// Ten minutes after the backup: prove the newest archive is readable
// (read or listed only; nothing is restored).
// Daily at 03:30, after the backup and its check: an encrypted copy of the newest backup leaves this host
// (no-op until BACKUP_OFFSITE_TARGET and BACKUP_ENCRYPTION_KEY_FILE are set; iclimate:health warns meanwhile).
Schedule::command('iclimate:backup-offsite')
    ->dailyAt('03:30')
    ->withoutOverlapping(60)
    ->appendOutputTo($automationLog('iclimate:backup-offsite'));

Schedule::command('iclimate:verify-backup')
    ->dailyAt('03:25')
    ->withoutOverlapping()
    ->appendOutputTo($automationLog('iclimate:verify-backup'));

// Manuscript – Naicel (2026-10-08), Phase 6: MAO alerts scheduled for later are published (and their farmers notified)
// within a minute of their time.
Schedule::command('iclimate:publish-scheduled-alerts')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->appendOutputTo($automationLog('iclimate:publish-scheduled-alerts'));

Schedule::command('associations:send-reminders')
    ->dailyAt('08:00')
    ->withoutOverlapping(5)
    ->appendOutputTo($automationLog('associations:send-reminders'));

// Audit 2026-11-14 (OPS-02, OPS-03, OPS-06, DATA-06): data that otherwise only grows. Scheduled-task history is kept
// 14 days and expired file-cache entries are removed; failed queue jobs are kept 30 days; expired password-reset
// tokens are removed. After the 03:15 backup and 03:25 verification, so the backup still holds what is removed.
Schedule::command('iclimate:housekeeping')
    ->dailyAt('03:40')
    ->withoutOverlapping(30)
    ->appendOutputTo($automationLog('iclimate:housekeeping'));

Schedule::command('queue:prune-failed --hours=720')
    ->dailyAt('03:45')
    ->withoutOverlapping(10)
    ->appendOutputTo($automationLog('queue:prune-failed --hours=720'));

Schedule::command('auth:clear-resets')
    ->dailyAt('03:50')
    ->withoutOverlapping(10)
    ->appendOutputTo($automationLog('auth:clear-resets'));

Schedule::command('iclimate:prune-logs --days=14')
    ->dailyAt('03:55')
    ->withoutOverlapping(10)
    ->appendOutputTo($automationLog('iclimate:prune-logs'));

// Audit 2026-11-18: one health check every 5 minutes; every FAIL (database down, ML or Reverb unreachable,
// stalled queue, stopped scheduler, low disk) lands in the application log with what to do.
Schedule::command('iclimate:health --log --restart-ml')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->appendOutputTo($automationLog('iclimate:health'));
