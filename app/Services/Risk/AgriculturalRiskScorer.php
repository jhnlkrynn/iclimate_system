<?php

namespace App\Services\Risk;

use App\Contracts\RiskMethodology;

/**
 * STATUS: REQUIRES METHODOLOGY VALIDATION (see App\Contracts\RiskMethodology). Not a validated risk model.
 *
 * NOTE ON METHODOLOGY: BARANGAY_EXPOSURE below and the risk-weighting formula
 * in score() are engineering-judgment placeholder values, not derived from
 * cited hazard/flood-zone/elevation data. See docs/system_audit_fix_plan.md
 * (Phase 3/4) for the plan to replace these with real MDRRMO/LGU hazard data
 * once available. Do not present this as empirically-derived risk analysis
 * without disclosing that caveat to whoever is viewing it.
 *
 * EXPECTED INPUT SEMANTICS (documentation only — no threshold/weight/formula
 * below was changed to write this note; see BarangayRiskMapService for the
 * caller-side fix that enforces these units):
 *  - rainfall: float, mm accumulated over a calendar MONTH (not a 24h/7-day
 *    forecast figure — the bands below, e.g. 180-280 "ideal", <80 "worst",
 *    are monthly-scale and will misclassify short-range readings).
 *  - temperature: float, °C, a current/instantaneous reading (this one IS
 *    correct as a live/forecast-current figure, unlike rainfall above).
 *  - predicted_yield: ?float, tons/hectare (see RiceProduction::$yield_per_hectare).
 *  - farm_type: string, 'Rainfed' or 'Irrigated' (case-insensitive).
 *  - humidity/wind are intentionally NOT direct scored inputs here — they
 *    only ever reach the score indirectly via the caller-supplied
 *    stress_factor_count.
 */
final class AgriculturalRiskScorer implements RiskMethodology
{
    // All 19 barangays (restored 2026-11-20 with LianBarangays; values as before the 2026-11-18 release).
    private const BARANGAY_EXPOSURE = [
        'Bagong Pook' => 0.55,
        'Balibago' => 0.70,
        'Barangay 1 (Pob.)' => 0.50,
        'Barangay 2 (Pob.)' => 0.50,
        'Barangay 3 (Pob.)' => 0.55,
        'Barangay 4 (Pob.)' => 0.55,
        'Barangay 5 (Pob.)' => 0.50,
        'Binubusan' => 0.45,
        'Bungahan' => 0.65,
        'Cumba' => 0.80,
        'Humayingan' => 0.75,
        'Kapito' => 0.70,
        'Lumaniag' => 0.55,
        'Luyahan' => 0.75,
        'Malaruhatan' => 0.80,
        'Matabungkay' => 0.90,
        'Prenza' => 0.65,
        'Puting-Kahoy' => 0.75,
        'San Diego' => 0.85,
    ];

    private const RAINFALL_WEIGHT = 0.34;

    private const YIELD_WEIGHT = 0.27;

    private const BARANGAY_EXPOSURE_WEIGHT = 0.18;

    private const TEMPERATURE_WEIGHT = 0.14;

    /**
     * SQA 2026-12-05 (TC-ACC-003): the weighted sum averages a severe hazard away (heavy rain and flooding on an
     * irrigated farm in a low-exposure barangay such as Binubusan came out Moderate). A hazard that by itself
     * threatens the crop sets the lowest level the score can have, whatever the other factors are:
     *   flooding  monthly rainfall above FLOOD_RAINFALL_MM (DecisionSupportService's "Flooding risk", High severity),
     *             on any farm: irrigation does not drain a flooded field
     *   drought   monthly rainfall below DROUGHT_RAINFALL_MM ("Drought stress", High) on a rainfed farm; an irrigated
     *             farm has its own water, so its drought risk stays the weighted score
     *   wet field monthly rainfall above WET_FIELD_RAINFALL_MM up to the flood line ("Wet field risk", Moderate), on any
     *             farm: at least Moderate, as the advice for it is "plant with caution and monitor field drainage"
     * The floor is the level's lowest score (High, or Moderate for a wet field); Severe still comes from the score.
     */
    public const FLOOD_RAINFALL_MM = 350.0;

    public const DROUGHT_RAINFALL_MM = 80.0;

    public const WET_FIELD_RAINFALL_MM = 280.0;

    private const HAZARD_FLOOR = ['flooding' => 0.68, 'drought' => 0.68, 'wet_field' => 0.45];

    /**
     * The weighting/placeholder-data caveat from this class's own docblock,
     * reused verbatim so any user-facing explanation of the score carries it.
     */
    public const METHODOLOGY_CAVEAT = 'Barangay exposure ratings and these weights are engineering-judgment placeholders, not yet derived from validated MDRRMO/LGU hazard data. Treat this score as a planning aid, not a certified hazard assessment.';

    /**
     * @param  array{rainfall: float, temperature: float, predicted_yield: ?float, farm_type: string, barangay: string, stress_factor_count: int}  $input
     * @return array{score: float, level: string, label: string, color: string, components: array<string, array{value: float, weighted: float, label: string}>}
     */
    public function score(array $input): array
    {
        $c = $this->components($input);

        $score = ($c['rainfallRisk'] * self::RAINFALL_WEIGHT)
            + ($c['yieldRisk'] * self::YIELD_WEIGHT)
            + ($c['temperatureRisk'] * self::TEMPERATURE_WEIGHT)
            + ($c['exposure'] * self::BARANGAY_EXPOSURE_WEIGHT)
            + $c['farmExposure']
            + $c['stressPenalty'];
        $score = max($score, $c['hazardFloor']);

        $score = round(max(0.05, min(0.98, $score)), 2);
        $level = $this->levelFromScore($score);

        return [
            'score' => $score,
            'level' => $level,
            'label' => $level.' Risk',
            'color' => match ($level) {
                'Severe', 'High' => 'red',
                'Moderate' => 'yellow',
                default => 'green',
            },
            // Contribution breakdown for the "how was this risk calculated"
            // view — same subscores used above, not a separate calculation.
            'components' => [
                'rainfall' => ['value' => $c['rainfallRisk'], 'weighted' => round($c['rainfallRisk'] * self::RAINFALL_WEIGHT, 3), 'label' => 'Rainfall risk'],
                'yield' => ['value' => $c['yieldRisk'], 'weighted' => round($c['yieldRisk'] * self::YIELD_WEIGHT, 3), 'label' => 'Rice yield risk'],
                'temperature' => ['value' => $c['temperatureRisk'], 'weighted' => round($c['temperatureRisk'] * self::TEMPERATURE_WEIGHT, 3), 'label' => 'Temperature risk'],
                'exposure' => ['value' => $c['exposure'], 'weighted' => round($c['exposure'] * self::BARANGAY_EXPOSURE_WEIGHT, 3), 'label' => 'Barangay exposure (placeholder estimate)'],
                'farm_type' => ['value' => $c['farmExposure'], 'weighted' => round($c['farmExposure'], 3), 'label' => strtolower($c['farmType']) === 'rainfed' ? 'Rainfed farm exposure' : 'Irrigated farm exposure'],
                'stress_factors' => ['value' => $c['stressPenalty'], 'weighted' => round($c['stressPenalty'], 3), 'label' => 'Recent stress factors'],
            ] + ($c['hazard'] !== null ? [
                'hazard_floor' => ['value' => $c['hazardFloor'], 'weighted' => round($c['hazardFloor'], 3), 'label' => $this->hazardLabel($c['hazard']).($c['hazard'] === 'wet_field' ? ' (at least Moderate risk)' : ' (at least High risk)')],
            ] : []),
        ];
    }

    /**
     * Breaks the score() computation down into labeled, weighted factors so
     * the UI can show *why* a score is what it is, using the exact same
     * inputs and formula — never a separately-maintained approximation.
     *
     * @param  array{rainfall: float, temperature: float, predicted_yield: ?float, farm_type: string, barangay: string, stress_factor_count: int}  $input
     * @return array{factors: list<array{key: string, label: string, weight_percent: ?int, risk_value: ?float, contribution: float, detail: string}>, caveat: string}
     */
    public function explain(array $input): array
    {
        $c = $this->components($input);

        $factors = [
            [
                'key' => 'rainfall',
                'label' => 'Rainfall level',
                'weight_percent' => (int) round(self::RAINFALL_WEIGHT * 100),
                'risk_value' => $c['rainfallRisk'],
                'contribution' => round($c['rainfallRisk'] * self::RAINFALL_WEIGHT, 3),
                'detail' => 'Based on '.number_format($c['rainfall'], 1).' mm of recorded/forecast rainfall.',
            ],
            [
                'key' => 'predicted_yield',
                'label' => 'Predicted rice yield',
                'weight_percent' => (int) round(self::YIELD_WEIGHT * 100),
                'risk_value' => $c['yieldRisk'],
                'contribution' => round($c['yieldRisk'] * self::YIELD_WEIGHT, 3),
                'detail' => $c['yield'] !== null
                    ? 'Based on a predicted yield of '.number_format($c['yield'], 2).' t/ha.'
                    : 'No yield prediction was available, so this factor defaults to a moderate risk value.',
            ],
            [
                'key' => 'barangay_exposure',
                'label' => 'Barangay exposure',
                'weight_percent' => (int) round(self::BARANGAY_EXPOSURE_WEIGHT * 100),
                'risk_value' => $c['exposure'],
                'contribution' => round($c['exposure'] * self::BARANGAY_EXPOSURE_WEIGHT, 3),
                'detail' => ($c['barangay'] !== '' ? $c['barangay'] : 'This barangay').' has a '.$this->exposureLabel($c['barangay']).' baseline exposure rating.',
            ],
            [
                'key' => 'temperature',
                'label' => 'Temperature',
                'weight_percent' => (int) round(self::TEMPERATURE_WEIGHT * 100),
                'risk_value' => $c['temperatureRisk'],
                'contribution' => round($c['temperatureRisk'] * self::TEMPERATURE_WEIGHT, 3),
                'detail' => 'Based on '.number_format($c['temperature'], 1).'°C recorded/forecast temperature.',
            ],
            [
                'key' => 'farm_type',
                'label' => 'Farm type adjustment',
                'weight_percent' => null,
                'risk_value' => null,
                'contribution' => round($c['farmExposure'], 3),
                'detail' => strtolower($c['farmType']) === 'rainfed'
                    ? 'Rainfed farms add a higher baseline exposure than irrigated farms (+0.10).'
                    : 'Irrigated farms add a lower baseline exposure than rainfed farms (+0.03).',
            ],
            [
                'key' => 'stress_factors',
                'label' => 'Compounding stress factors',
                'weight_percent' => null,
                'risk_value' => null,
                'contribution' => round($c['stressPenalty'], 3),
                'detail' => $c['stressFactorCount'] > 0
                    ? $c['stressFactorCount'].' active stress factor(s) (e.g. drought, flooding, strong wind) added a small penalty.'
                    : 'No compounding stress factors were detected.',
            ],
        ];
        if ($c['hazard'] !== null) {
            $factors[] = [
                'key' => 'hazard_floor',
                'label' => $this->hazardLabel($c['hazard']),
                'weight_percent' => null,
                'risk_value' => null,
                'contribution' => round($c['hazardFloor'], 3),
                'detail' => match ($c['hazard']) {
                    'flooding' => 'Rainfall of '.number_format($c['rainfall'], 1).' mm is above '.number_format(self::FLOOD_RAINFALL_MM, 0).' mm, enough to flood the field, so the risk is at least High whatever the farm type or barangay.',
                    'drought' => 'Rainfall of '.number_format($c['rainfall'], 1).' mm is below '.number_format(self::DROUGHT_RAINFALL_MM, 0).' mm on a rainfed farm with no other water, so the risk is at least High.',
                    default => 'Rainfall of '.number_format($c['rainfall'], 1).' mm is above '.number_format(self::WET_FIELD_RAINFALL_MM, 0).' mm, so fields may waterlog and the risk is at least Moderate.',
                },
            ];
        }

        return [
            'factors' => $factors,
            'caveat' => self::METHODOLOGY_CAVEAT,
        ];
    }

    /**
     * Shared computation behind score() and explain() — kept in one place so
     * the two never drift apart.
     *
     * @param  array{rainfall: float, temperature: float, predicted_yield: ?float, farm_type: string, barangay: string, stress_factor_count: int}  $input
     */
    private function components(array $input): array
    {
        $rainfall = (float) ($input['rainfall'] ?? 0);
        $temperature = (float) ($input['temperature'] ?? 0);
        $yield = $input['predicted_yield'] ?? null;
        $yield = $yield !== null ? (float) $yield : null;
        $farmType = (string) ($input['farm_type'] ?? 'Rainfed');
        $barangay = (string) ($input['barangay'] ?? '');
        $stressFactorCount = (int) ($input['stress_factor_count'] ?? 0);

        $rainfallRisk = match (true) {
            $rainfall <= 0 => 0.60,
            $rainfall < 80 => 0.95,
            $rainfall < 120 => 0.75,
            $rainfall <= 280 => 0.22,
            $rainfall <= 350 => 0.62,
            default => 0.92,
        };

        $yieldRisk = match (true) {
            $yield === null => 0.55,
            $yield < 2 => 0.95,
            $yield < 3 => 0.78,
            $yield < 4 => 0.48,
            default => 0.18,
        };

        $temperatureRisk = match (true) {
            $temperature >= 35 => 0.86,
            $temperature >= 32 => 0.64,
            $temperature < 22 && $temperature > 0 => 0.52,
            default => 0.24,
        };

        $exposure = self::BARANGAY_EXPOSURE[$barangay] ?? 0.55;
        $farmExposure = strtolower($farmType) === 'rainfed' ? 0.10 : 0.03;
        $stressPenalty = min(0.12, $stressFactorCount * 0.025);

        $hazard = match (true) {
            $rainfall > self::FLOOD_RAINFALL_MM => 'flooding',
            $rainfall > 0 && $rainfall < self::DROUGHT_RAINFALL_MM && strtolower($farmType) !== 'irrigated' => 'drought',
            $rainfall > self::WET_FIELD_RAINFALL_MM => 'wet_field',
            default => null,
        };

        return [
            'rainfall' => $rainfall,
            'temperature' => $temperature,
            'yield' => $yield,
            'farmType' => $farmType,
            'barangay' => $barangay,
            'stressFactorCount' => $stressFactorCount,
            'rainfallRisk' => $rainfallRisk,
            'yieldRisk' => $yieldRisk,
            'temperatureRisk' => $temperatureRisk,
            'exposure' => $exposure,
            'farmExposure' => $farmExposure,
            'stressPenalty' => $stressPenalty,
            'hazard' => $hazard,
            'hazardFloor' => $hazard !== null ? self::HAZARD_FLOOR[$hazard] : 0.0,
        ];
    }

    private function hazardLabel(string $hazard): string
    {
        return match ($hazard) {
            'flooding' => 'Flooding hazard',
            'drought' => 'Drought hazard (rainfed farm)',
            default => 'Wet field hazard',
        };
    }

    public function exposureLabel(string $barangay): string
    {
        $exposure = self::BARANGAY_EXPOSURE[$barangay] ?? 0.55;

        return match (true) {
            $exposure >= 0.80 => 'high',
            $exposure >= 0.60 => 'moderate',
            default => 'low',
        };
    }

    private function levelFromScore(float $score): string
    {
        return match (true) {
            $score >= 0.85 => 'Severe',
            $score >= 0.68 => 'High',
            $score >= 0.45 => 'Moderate',
            default => 'Low',
        };
    }
}
