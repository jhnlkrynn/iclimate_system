<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Risk\HeatMapCases;
use App\Services\Risk\HeatMapLayerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HeatMapController extends Controller
{
    public function __invoke(Request $request, HeatMapLayerService $service): JsonResponse
    {
        // TC-LOC-001 (2026-12-07): level names and sources in the farmer's language, like the Heat Map page itself.
        $locale = $request->user()?->role === \App\Models\User::ROLE_FARMER ? \App\Support\FarmerLanguage::resolve($request) : 'en';

        if ($request->query('layer') === HeatMapCases::KEY) {
            return $this->cases($request, $locale);
        }

        return response()->json($service->get((string) $request->query('layer', 'weather_risk'), (string) $request->query('period', 'week'), $request->user(), $locale));
    }

    /** The Cases layer for ?season=current|previous|all. Counted fresh; a farmer's answer holds totals only. */
    private function cases(Request $request, string $locale): JsonResponse
    {
        $layer = app(HeatMapCases::class)->layer($request->user(), HeatMapCases::periodKey($request->query('season')), $locale);
        $view = ['r' => $layer, 'locale' => $locale, 't' => fn (string $key, array $replace = []) => trans('farmer.heat_map.'.$key, $replace, $locale)];

        return response()->json([
            'layer' => HeatMapCases::KEY,
            'season' => $layer['period'],
            'period_label' => $layer['period_label'],
            'updated_at' => null,
            'source' => $layer['source'],
            'summary' => ['count' => count($layer['barangays']), 'total' => $layer['total']],
            'barangays' => array_values($layer['barangays']),
            'html' => view('heat-map.cases-summary', $view)->render(),
            'legend' => view('heat-map.cases-legend', $view)->render(),
        ]);
    }
}
