<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AI\BarangayInsightService;
use App\Support\FarmerLanguage;
use App\Support\LianBarangays;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Barangay insight.
 *  - show(): the MAO page for one barangay (SQA 2026-12-05, TC-BRG-001, route mao.barangays.insight): registered
 *    farmers, farm area, the current weekly risk (the Heat Map's own rating) and the yield history from Rice Production
 *    records. Stored data only; it never calls a weather or AI provider.
 *  - __invoke(): the Barangay AI Insight answer (JSON), ?lang=en|fil. Still unrouted since the 2026-10 cleanup (its
 *    Groq call must not run on a page request); kept with App\Services\AI\BarangayInsightService. Never answers 500.
 */
class BarangayInsightController extends Controller
{
    public function show(string $barangay): View
    {
        $name = LianBarangays::canonicalName($barangay);
        abort_if($name === null, 404);

        $profile = \App\Models\BarangayProfile::query()->where('barangay', $name)->first();
        $farmerProfiles = \App\Models\FarmerProfile::query()->get(['id', 'user_id', 'barangay'])
            ->filter(fn ($p): bool => LianBarangays::canonicalName((string) $p->barangay) === $name);
        $farms = \App\Support\SchemaCache::hasTable('farms')
            ? \App\Models\Farm::query()->active()->get()->filter(fn ($farm): bool => LianBarangays::canonicalName((string) $farm->barangay) === $name)
            : collect();
        $knownAreas = $farms->map(fn ($farm) => $farm->knownHectares())->filter(fn ($ha) => $ha !== null);

        $risk = rescue(fn (): array => app(\App\Services\Risk\BarangayWeekRiskService::class)->forRange('week'), [], false);
        $rating = $risk['barangays'][$name] ?? ['level' => 'nodata'];

        $history = \App\Models\RiceProduction::query()
            ->get(['barangay', 'season', 'year', 'irrigation_type', 'yield_per_hectare', 'area_harvested_hectares', 'area_hectares', 'total_production', 'verified_at'])
            ->filter(fn ($row): bool => LianBarangays::canonicalName((string) $row->barangay) === $name && $row->yield_per_hectare !== null)
            ->groupBy(fn ($row): string => $row->year.'|'.$row->season)
            ->map(function ($rows, string $key): array {
                [$year, $season] = explode('|', $key, 2);
                $area = (float) $rows->sum(fn ($r) => (float) ($r->area_harvested_hectares ?? $r->area_hectares ?? 0));
                // Area-weighted when every row has an area, else the plain mean of the recorded yields.
                $weighted = $area > 0 && $rows->every(fn ($r) => (float) ($r->area_harvested_hectares ?? $r->area_hectares ?? 0) > 0)
                    ? $rows->sum(fn ($r) => (float) $r->yield_per_hectare * (float) ($r->area_harvested_hectares ?? $r->area_hectares)) / $area
                    : (float) $rows->avg(fn ($r) => (float) $r->yield_per_hectare);

                return ['year' => (int) $year, 'season' => $season, 'yield' => round($weighted, 2), 'area' => $area > 0 ? round($area, 2) : null,
                    'records' => $rows->count(), 'validated' => $rows->whereNotNull('verified_at')->count()];
            })
            ->sortByDesc(fn (array $r) => sprintf('%04d-%s', $r['year'], $r['season'] === 'Wet' ? '2' : '1'))
            ->values();

        return view('mao.barangay-insight', [
            'barangay' => $name,
            'displayName' => \App\Services\Risk\HeatMapPanel::displayName($name),
            'profile' => $profile,
            'farmers' => $farmerProfiles->count(),
            'farmCount' => $farms->count(),
            'farmArea' => $knownAreas->isNotEmpty() ? round((float) $knownAreas->sum(), 2) : null,
            'unmeasuredFarms' => $farms->count() - $knownAreas->count(),
            'risk' => $rating,
            'riskUpdated' => $risk['updated_at'] ?? null,
            'history' => $history,
        ]);
    }

    public function __invoke(Request $request, string $barangay, BarangayInsightService $insights): JsonResponse
    {
        $language = $request->query('lang');
        $language = is_string($language) && in_array($language, BarangayInsightService::LANGUAGES, true)
            ? $language
            : FarmerLanguage::resolve($request);

        try {
            $insight = $insights->forBarangay($barangay, $language);
        } catch (Throwable $exception) {
            Log::error('Barangay AI insight endpoint failed.', ['barangay' => $barangay, 'message' => $exception->getMessage()]);

            return response()->json([
                'status' => 'unavailable',
                'message' => 'AI insight is temporarily unavailable.',
            ]);
        }

        if ($insight === null) {
            return response()->json([
                'status' => 'not_found',
                'message' => "'{$barangay}' is not one of Lian's 19 barangays.",
            ], 404);
        }

        // Only whether this is the signed-in farmer's own barangay; nothing else about the farmer is sent.
        $user = $request->user();
        $own = $user?->role === User::ROLE_FARMER ? LianBarangays::canonicalName($user->registeredBarangay()) : null;

        return response()->json(['status' => 'ok', 'is_own_barangay' => $own === $insight['barangay']] + $insight);
    }
}
