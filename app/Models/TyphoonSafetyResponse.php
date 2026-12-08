<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $event_key
 * @property string $event_title
 * @property string $status
 * @property string|null $note
 * @property \Illuminate\Support\Carbon $responded_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User|null $farmer
 */
class TyphoonSafetyResponse extends Model
{
    use \App\Models\Concerns\KeepsDatabaseClockColumns;

    /** MariaDB refreshes this column itself on UPDATE (Manila clock); see KeepsDatabaseClockColumns. */
    public const DATABASE_CLOCK_COLUMNS = ['responded_at'];

    use HasFactory;

    public const STATUS_SAFE = 'safe';

    public const STATUS_NEEDS_HELP = 'needs_help';

    protected $fillable = [
        'user_id',
        'event_key',
        'event_title',
        'status',
        'note',
        'responded_at',
    ];

    protected $casts = [
        'responded_at' => 'datetime',
    ];

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function statusLabel(): string
    {
        return $this->status === self::STATUS_SAFE ? 'Safe' : 'Needs help';
    }
}
