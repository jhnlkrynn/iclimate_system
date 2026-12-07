<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Risk\HeatMapLayerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HeatMapController extends Controller
{
    public function __invoke(Request $request, HeatMapLayerService $service): JsonResponse
    {
        // TC-LOC-001 (2026-12-07): level names and sources in the farmer's language, like the Heat Map page itself.
        $locale = $request->user()?->role === \App\Models\User::ROLE_FARMER ? \App\Support\FarmerLanguage::resolve($request) : 'en';

        return response()->json($service->get((string) $request->query('layer', 'weather_risk'), (string) $request->query('period', 'week'), $request->user(), $locale));
    }
}
