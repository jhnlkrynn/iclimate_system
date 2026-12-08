<?php

namespace App\Models;

use App\Support\RiceSeason;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Manuscript – Naicel (2026-10-08), Phase 5: one requested rice-yield prediction and its result (see the migration).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $farm_id
 * @property string $scope
 * @property string|null $barangay
 * @property string $season
 * @property string $farm_type
 * @property string|null $area_hectares
 * @property \Illuminate\Support\Carbon $target_month
 * @property string $status
 * @property string|null $predicted_yield
 * @property string|null $total_tons
 * @property string|null $historical_average
 * @property string|null $impact_level
 * @property string|null $error
 * @property array|null $details
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property bool|null $useful
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read Farm|null $farm
 */
class YieldPredictionRequest extends Model
{
    public const SCOPE_FARM = 'farm';

    public const SCOPE_BARANGAY = 'barangay';

    public const SCOPE_MUNICIPAL = 'municipal';

    public const QUEUED = 'queued';

    public const PROCESSING = 'processing';

    public const DONE = 'done';

    public const FAILED = 'failed';

    /** The usual harvest month of each season: the month a season's prediction is made for. */
    public const HARVEST_MONTH = [RiceSeason::WET => 9, RiceSeason::DRY => 3];

    protected $fillable = [
        'user_id', 'farm_id', 'scope', 'barangay', 'season', 'farm_type', 'area_hectares', 'target_month', 'status',
        'predicted_yield', 'total_tons', 'historical_average', 'impact_level', 'error', 'details', 'completed_at', 'useful',
    ];

    protected $casts = [
        'area_hectares' => 'decimal:2',
        'predicted_yield' => 'decimal:2',
        'total_tons' => 'decimal:2',
        'historical_average' => 'decimal:2',
        'target_month' => 'date',
        'details' => 'array',
        'completed_at' => 'datetime',
        'useful' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }

    /** True when the result is the labelled baseline estimate (an average of past seasons), not a model estimate. */
    public function isBaseline(): bool
    {
        return ($this->details['method'] ?? null) === \App\Services\Prediction\YieldBaselineEstimate::METHOD;
    }

    /** True when a finished result may be shown as a number: a baseline always, a model estimate only through the gate. */
    public function showsResult(): bool
    {
        return $this->status === self::DONE && $this->predicted_yield !== null
            && ($this->isBaseline() || \App\Services\Prediction\YieldModelGate::showsStoredEstimate());
    }

    /** The next harvest month of the season from today (inside the 12 months the weather forecast covers). */
    public static function targetMonthFor(string $season, ?CarbonImmutable $today = null): CarbonImmutable
    {
        $today ??= CarbonImmutable::now(\App\Support\BusinessClock::timezone())->startOfMonth();
        $target = $today->setDate($today->year, self::HARVEST_MONTH[$season], 1);

        return $target->lt($today) ? $target->addYear() : $target;
    }

    /** Deterministic signature of the weather forecast payload so repeat requests can detect forecast updates. */
    public static function forecastHash(mixed $predictions): ?string
    {
        if (! is_array($predictions) || $predictions === []) {
            return null;
        }

        ksort($predictions);

        return sha1((string) json_encode($predictions));
    }
}
