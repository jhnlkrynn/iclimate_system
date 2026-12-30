<?php

namespace App\Http\Controllers;

use App\Services\Farmer\FarmResultsExplorationService;
use App\Support\ActiveFarm;
use App\Support\BusinessClock;
use App\Support\FarmerLanguage;
use App\Support\RiceSeason;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FarmerExploreResultsController extends Controller
{
    public function __invoke(Request $request, FarmResultsExplorationService $service): View
    {
        $user = $request->user();
        $locale = FarmerLanguage::resolve($request);
        $activeFarm = ActiveFarm::available() ? ActiveFarm::current($user) : null;

        $now = CarbonImmutable::now(BusinessClock::timezone());
        $window = RiceSeason::window($now);
        $defaultBarangay = $user->registeredBarangay() ?? $activeFarm?->barangay;
        $defaultType = $activeFarm?->farm_type ?: 'Irrigated';
        $defaultSeason = $window['season'];
        $defaultYear = (int) $window['start']->year;

        $defaults = [
            'farm_type' => $defaultType,
            'barangay' => $defaultBarangay,
            'season' => $defaultSeason,
            'year' => $defaultYear,
            'variety_id' => null,
        ];

        $sessionKey = 'explore_results.filters.'.$user->id;

        if ($request->boolean('reset')) {
            $request->session()->forget($sessionKey);
            $filters = $defaults;
        } elseif ($request->query() !== []) {
            $filters = [
                'farm_type' => $request->query('farm_type', $defaultType),
                'barangay' => $request->has('barangay') ? ($request->query('barangay') ?: null) : $defaultBarangay,
                'season' => $request->has('season') ? ($request->query('season') ?: null) : null,
                'year' => $request->has('year') ? ($request->query('year') ? (int) $request->query('year') : null) : null,
                'variety_id' => $request->query('variety_id') ? (int) $request->query('variety_id') : null,
            ];
            $request->session()->put($sessionKey, $filters);
        } else {
            $filters = $request->session()->get($sessionKey, $defaults);
        }

        return view('farmer.explore-results', [
            'result' => $service->explore($filters, $locale),
            'options' => $service->filterOptions(),
            // Panel revision: the MAO dashboard's Lian-wide season totals, for farmers too (no farmer or barangay is named).
            'lianProduction' => rescue(fn (): array => app(\App\Services\Analytics\LianRiceProduction::class)->bySeason(), ['state' => 'nodata'], false),
            'locale' => $locale,
            'currentSeason' => $defaultSeason,
            'currentYear' => $defaultYear,
        ]);
    }
}
