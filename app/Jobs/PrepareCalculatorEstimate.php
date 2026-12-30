<?php

namespace App\Jobs;

use App\Services\Prediction\YieldCalculator;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Runs the rice-yield model for one set of Yield & Input Calculator choices and keeps the answer in the cache. Always a
 * queued job (TC-MYP-005): the page asks again until it is ready. It is not saved as a yield request, so trying out
 * choices never changes a farmer's own estimate or history.
 */
class PrepareCalculatorEstimate implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 150;

    public function __construct(public string $season, public string $farmType, public ?string $barangay, public float $area) {}

    public function uniqueId(): string
    {
        return YieldCalculator::cacheKey($this->season, $this->farmType, $this->barangay, $this->area);
    }

    public static function start(string $season, string $farmType, ?string $barangay, float $area): void
    {
        self::dispatch($season, $farmType, $barangay, $area)
            ->onConnection((string) config('services.farming_ai.queue_connection', 'database'))
            ->onQueue((string) config('services.farming_ai.queue', 'analytics'));
    }

    public function handle(YieldCalculator $calculator): void
    {
        $calculator->run($this->season, $this->farmType, $this->barangay, $this->area);
    }
}
