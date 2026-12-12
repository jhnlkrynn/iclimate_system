<?php

namespace App\Console\Commands;

use App\Models\PlantingAdvisory;
use App\Services\Advisories\AdvisoryTranslation;
use Illuminate\Console\Command;

/** Makes the Filipino of every advisory in effect (or scheduled) that has none yet; also retries failed tries. */
class TranslateAdvisories extends Command
{
    protected $signature = 'iclimate:translate-advisories {--limit=40 : At most this many AI translations in one run}';

    protected $description = 'Translate advisories in effect (PAGASA and MAO text) into Filipino';

    public function handle(AdvisoryTranslation $translation): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $done = $failed = 0;
        $pending = PlantingAdvisory::query()
            ->where(fn ($q) => $q->active()->orWhere('status', PlantingAdvisory::STATUS_SCHEDULED))
            ->latest('id')->take(500)->get()
            ->filter(fn (PlantingAdvisory $a) => AdvisoryTranslation::needsTranslation($a))
            ->take($limit);

        foreach ($pending as $advisory) {
            $translation->translateAndStore($advisory) ? $done++ : $failed++;
        }
        $this->info("Translated {$done} advisories into Filipino; {$failed} failed (retried next run).");

        return self::SUCCESS;
    }
}
