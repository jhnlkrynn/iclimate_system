<?php

namespace App\Jobs;

use App\Models\PlantingAdvisory;
use App\Services\Advisories\AdvisoryTranslation;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Makes the Filipino of one advisory (PAGASA bulletin or MAO text) in the background, right after it is saved, so a
 * farmer who reads in Filipino gets it in Filipino (AdvisoryTranslation). A failed try is picked up again by the
 * hourly iclimate:translate-advisories.
 */
class TranslateAdvisoryToFilipino implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 90;

    public int $uniqueFor = 600;

    public function __construct(public int $advisoryId) {}

    public function uniqueId(): string
    {
        return 'advisory-fil-'.$this->advisoryId;
    }

    public function handle(AdvisoryTranslation $translation): void
    {
        $advisory = PlantingAdvisory::query()->find($this->advisoryId);
        if ($advisory !== null) {
            $translation->translateAndStore($advisory);
        }
    }
}
