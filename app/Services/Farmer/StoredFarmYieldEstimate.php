<?php

namespace App\Services\Farmer;

use App\Models\Farm;
use App\Models\User;
use App\Models\YieldPredictionRequest;
use App\Support\LocalDate;

/**
 * The farm's own stored yield estimate: the latest finished request of the Yield Prediction page (analysis.yield) for
 * one farm. One lookup for the farmer dashboard's "Expected yield" card (TC-FDB-009) and Climora's answer to "What is
 * my expected harvest?" (TC-AI-004), so they always name the same figure. Nothing is worked out here: a request that
 * did not finish, or a model estimate the accuracy gate does not show, is never returned.
 */
final class StoredFarmYieldEstimate
{
    /** @param  ?string  $season  Wet / Dry to only take an estimate for that season */
    public function latest(User $user, ?Farm $farm, ?string $season = null): ?YieldPredictionRequest
    {
        return YieldPredictionRequest::query()
            ->with('farm:id,farm_name,barangay')
            ->where('user_id', $user->getKey())
            ->where('scope', YieldPredictionRequest::SCOPE_FARM)
            ->where('status', YieldPredictionRequest::DONE)
            ->whereNotNull('predicted_yield')
            ->when($farm !== null, fn ($q) => $q->where('farm_id', $farm->getKey()))
            ->when($season !== null, fn ($q) => $q->where('season', $season))
            ->orderByDesc('completed_at')->orderByDesc('id')
            ->limit(10)->get()
            ->first(fn (YieldPredictionRequest $r): bool => $r->showsResult());
    }

    /** "Dry season · harvest Mar 2027" in the given language. */
    public static function seasonText(YieldPredictionRequest $record, string $locale): string
    {
        $season = __('yield_request.season_short_'.strtolower((string) $record->season), [], $locale);
        if ($record->target_month === null) {
            return $season;
        }

        return __('farmer.kpis.stored_yield.season', ['season' => $season, 'month' => LocalDate::format($record->target_month, 'M Y', $locale)], $locale);
    }
}
