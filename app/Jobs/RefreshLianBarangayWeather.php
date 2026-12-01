<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;

/**
 * Refreshes the shared weather for all 19 Lian barangays (one batched Open-Meteo request), then the barangay risk,
 * flood and drought ratings, by running iclimate:refresh-barangay-weather on a queue worker.
 *
 * Dispatched by the scheduler every 10 minutes (routes/console.php) and by Climora when a barangay reading is due, so
 * no web request ever waits for the provider: pages and chat answer from the cached readings, and the next read gets
 * the new ones. Needs `php artisan queue:work` running (see README "Background workers").
 */
class RefreshLianBarangayWeather implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    /** One refresh waits in the queue at a time, however many requests ask (held until it has run, at most 5 minutes). */
    public int $uniqueFor = 300;

    public function __construct(public ?string $priorityBarangay = null) {}

    public function uniqueId(): string
    {
        return 'lian-barangay-weather';
    }

    public function handle(): void
    {
        Artisan::call('iclimate:refresh-barangay-weather', array_filter(['--priority' => $this->priorityBarangay]));

        // Same file the scheduled command used to append to (routes/console.php $automationLog).
        rescue(fn () => file_put_contents(
            storage_path('logs/automation-refresh-barangay-weather.log'),
            '['.now()->toDateTimeString().'] '.trim(Artisan::output()).PHP_EOL,
            FILE_APPEND | LOCK_EX,
        ), report: false);
    }
}
