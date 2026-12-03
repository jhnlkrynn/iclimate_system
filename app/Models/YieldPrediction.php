<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One saved current-season rice-yield estimate for a farm or a barangay (App\Services\Prediction\YieldPredictionStore). */
class YieldPrediction extends Model
{
    use Concerns\StoresInstantsInUtc;

    /** Filled with Manila-zoned times by the yield services; stored as UTC like every other timestamp. */
    public const UTC_INSTANT_COLUMNS = ['generated_at'];

    public const SCOPE_FARM = 'farm';

    public const SCOPE_BARANGAY = 'barangay';

    protected $fillable = [
        'scope', 'subject_key', 'farm_id', 'user_id', 'barangay', 'predicted_yield', 'classification', 'basis',
        'period', 'farms_used', 'area_hectares', 'season_start', 'season', 'season_label', 'target_month', 'model_version',
        'model_input', 'reasons', 'generated_at',
    ];

    /** season_start stays a plain Y-m-d string, so the (subject_key, season_start) lookup matches on every database. */
    protected function casts(): array
    {
        return [
            'predicted_yield' => 'float',
            'area_hectares' => 'float',
            'farms_used' => 'integer',
            'model_input' => 'array',
            'reasons' => 'array',
            'generated_at' => 'datetime',
        ];
    }
}
