<?php

namespace App\Models;

use App\Support\JsonColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $title
 * @property string $content
 * @property string|null $summary
 * @property string|null $message
 * @property string|null $recommended_action
 * @property string $severity
 * @property int $priority
 * @property string $type
 * @property string|null $advisory_type
 * @property string|null $target_barangay
 * @property int|null $target_barangay_id
 * @property string $target_scope
 * @property string|null $source
 * @property string|null $source_url
 * @property int|null $weather_data_id
 * @property int|null $advisory_rule_id
 * @property string|null $generation_key
 * @property bool $generated_automatically
 * @property bool $requires_review
 * @property \Illuminate\Support\Carbon|null $valid_from
 * @property \Illuminate\Support\Carbon|null $valid_until
 * @property \Illuminate\Support\Carbon|null $published_at
 * @property int|null $approved_by
 * @property \Illuminate\Support\Carbon|null $approved_at
 * @property string|null $rejection_reason
 * @property array|null $metadata
 * @property int $posted_by
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $scheduled_for
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read User|null $postedBy
 * @property-read User|null $approvedBy
 * @property-read ExternalWeatherData|null $weatherData
 * @property-read AdvisoryRule|null $rule
 * @property-read \Illuminate\Database\Eloquent\Collection<int, AdvisoryFeedback> $feedback
 */
class PlantingAdvisory extends Model
{
    use HasFactory, \App\Models\Concerns\RecordsAuthor;   // panel revision 4.4: created_by / updated_by

    public const TYPE_CLIMATE = 'climate';

    public const TYPE_PLANTING = 'planting';

    public const TYPE_HARVESTING = 'harvesting';

    public const TYPE_IRRIGATION = 'irrigation';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    /** SQA 2026-12-05 (TC-PAD-008): reviewed and approved by the MAO, not yet published (farmers do not see it yet). */
    public const STATUS_APPROVED = 'approved';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_ARCHIVED = 'archived';

    /** Manuscript – Naicel (2026-10-08): an MAO alert waiting for its scheduled_for time (iclimate:publish-scheduled-alerts). */
    public const STATUS_SCHEDULED = 'scheduled';

    public const SEVERITY_INFORMATION = 'information';

    public const SEVERITY_LOW = 'low';

    public const SEVERITY_MODERATE = 'moderate';

    public const SEVERITY_HIGH = 'high';

    public const SEVERITY_CRITICAL = 'critical';

    public const SOURCE_PAGASA_LEGACY = 'PAGASA';

    public const SOURCE_PAGASA_ONLINE_ADVISORY = 'PAGASA Online Advisory Page';

    public const SOURCE_PAGASA_WEEKLY_OUTLOOK = 'PAGASA Online Weekly Weather Outlook';

    protected $fillable = [
        'title',
        'content',
        'type',
        'advisory_type',
        'summary',
        'message',
        'recommended_action',
        'severity',
        'priority',
        'target_barangay',
        'target_barangay_id',
        'target_scope',
        'source',
        'source_url',
        'weather_data_id',
        'advisory_rule_id',
        'generation_key',
        'generated_automatically',
        'requires_review',
        'valid_from',
        'valid_until',
        'published_at',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'metadata',
        'posted_by',
        'status',
        'scheduled_for',   // Manuscript – Naicel (2026-10-08)
    ];

    protected $casts = [
        'metadata' => 'array',
        'generated_automatically' => 'boolean',
        'requires_review' => 'boolean',
        'valid_from' => 'datetime',
        'valid_until' => 'datetime',
        'published_at' => 'datetime',
        'approved_at' => 'datetime',
        'scheduled_for' => 'datetime',   // Manuscript – Naicel
    ];

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by')->withoutGlobalScope(\App\Models\Scopes\HideDeletedUsers::class);   // history keeps a deleted user's name
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withoutGlobalScope(\App\Models\Scopes\HideDeletedUsers::class);   // history keeps a deleted user's name
    }

    public function weatherData(): BelongsTo
    {
        return $this->belongsTo(ExternalWeatherData::class, 'weather_data_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AdvisoryRule::class, 'advisory_rule_id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(AdvisoryFeedback::class, 'planting_advisory_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->published()->notExpired();
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function scopePendingReview(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING_REVIEW);
    }

    /** Waiting for the MAO: not yet approved, or approved and not yet published. */
    public function scopeAwaitingMao(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_PENDING_REVIEW, self::STATUS_APPROVED]);
    }

    public function scopeForBarangay(Builder $query, ?string $barangay): Builder
    {
        return $query->where(function (Builder $builder) use ($barangay) {
            // metadata is text on the live database: JSON reads go through JsonColumn (a raw ->> is a PostgreSQL error).
            $builder->where(function (Builder $wide) {
                $wide->where(fn ($q) => $q->whereNull('target_barangay')->orWhere('target_barangay', '')->orWhere('target_scope', 'municipality'));
                JsonColumn::whereKeyMissingOrNot($wide, 'metadata', 'scope_type', 'barangay');
            });

            if ($barangay) {
                $builder->orWhere('target_barangay', $barangay);
                JsonColumn::orWhereContains($builder, 'metadata', 'pagasa_barangay_matches', $barangay);
            }
        });
    }

    public function scopeOfType(Builder $query, ?string $type): Builder
    {
        return $type ? $query->where('advisory_type', $type) : $query;
    }

    public function scopeNotExpired(Builder $query): Builder
    {
        return $query->where(function (Builder $builder) {
            $builder->whereNull('valid_until')->orWhere('valid_until', '>=', now());
        })->where(function (Builder $builder) {
            $builder->whereNull('valid_from')->orWhere('valid_from', '<=', now());
        });
    }

    /**
     * One advisory per rule and target. A rule runs for several windows (hourly, 24-hour, 7-day, 16-day) and every
     * forecast run makes its own copy, so the same advice ("Supplemental Irrigation May Be Needed") could be listed
     * four times. 2026-12-12: a newer run now ends the older ones (AdvisoryRuleEngine::supersede), so here only the
     * nearest window is kept: the one in effect that ends first (then the newest). Nothing is changed in the table.
     * PAGASA and hand-written advisories have no rule and are never hidden.
     */
    public function scopeLatestRuns(Builder $query): Builder
    {
        $table = $query->getModel()->getTable();
        $far = "'9999-12-31 00:00:00'";

        return $query->whereNotExists(function ($other) use ($table, $far) {
            $other->selectRaw('1')
                ->from($table.' as other')
                ->whereColumn('other.advisory_rule_id', $table.'.advisory_rule_id')
                ->whereRaw("coalesce(other.target_barangay, '') = coalesce({$table}.target_barangay, '')")
                ->whereColumn('other.id', '!=', $table.'.id')
                ->where('other.status', self::STATUS_PUBLISHED)
                ->where(fn ($q) => $q->whereNull('other.valid_until')->orWhere('other.valid_until', '>=', now()))
                ->where(fn ($q) => $q->where(fn ($v) => $v->whereNull('other.valid_from')->orWhere('other.valid_from', '<=', now())))
                ->where(fn ($q) => $q
                    ->whereRaw("coalesce(other.valid_until, {$far}) < coalesce({$table}.valid_until, {$far})")
                    ->orWhere(fn ($tie) => $tie
                        ->whereRaw("coalesce(other.valid_until, {$far}) = coalesce({$table}.valid_until, {$far})")
                        ->whereColumn('other.id', '>', $table.'.id')));
        });
    }

    public function scopeFromPagasaOnline(Builder $query): Builder
    {
        return $query->whereIn('source', self::pagasaOnlineSources());
    }

    public static function pagasaOnlineSources(): array
    {
        return [
            self::SOURCE_PAGASA_LEGACY,
            self::SOURCE_PAGASA_ONLINE_ADVISORY,
            self::SOURCE_PAGASA_WEEKLY_OUTLOOK,
        ];
    }

    public function isActive(): bool
    {
        $now = now();

        return $this->status === self::STATUS_PUBLISHED
            && (! $this->valid_from || $this->valid_from->lte($now))
            && (! $this->valid_until || $this->valid_until->gte($now));
    }

    public function isOfficialPagasa(): bool
    {
        $url = $this->source_url ?: data_get($this->metadata, 'pagasa_source_url');

        return in_array($this->source, self::pagasaOnlineSources(), true)
            && (bool) preg_match('#^https://(?:[a-z0-9-]+\.)?pagasa\.dost\.gov\.ph/#i', (string) $url);
    }

    public function typeLabel(): string
    {
        return str((string) ($this->advisory_type ?: $this->type))->replace('_', ' ')->headline()->toString();
    }

    public function severityLabel(): string
    {
        return str((string) $this->severity)->replace('_', ' ')->headline()->toString();
    }

    public function statusLabel(): string
    {
        return str((string) $this->status)->replace('_', ' ')->headline()->toString();
    }

    public function sourceLabel(): string
    {
        if ($this->source === self::SOURCE_PAGASA_LEGACY) {
            return 'PAGASA Online Advisory Page';
        }

        return $this->source ?: 'Open-Meteo Forecast API + iClimate Decision Rules';
    }

    /**
     * Plain-language source for Farmer/MAO screens. The raw provider name from
     * sourceLabel() stays available for IT (advisory detail page).
     */
    public function plainSourceLabel(): string
    {
        $label = $this->sourceLabel();

        if (stripos($label, 'pagasa') !== false) {
            return 'PAGASA';
        }

        if (stripos($label, 'open-meteo') !== false) {
            return (string) __('advisory_modal.live_source');
        }

        return $label;
    }

    public function horizonLabel(): string
    {
        return (string) data_get($this->metadata, 'advisory_horizon_label', 'Forecast');
    }

    public function targetLabel(): string
    {
        return $this->target_barangay ?: 'All Barangays';
    }

    public function typeBadgeClass(): string
    {
        return [
            self::TYPE_CLIMATE => 'text-bg-primary',
            self::TYPE_PLANTING => 'text-bg-success',
            self::TYPE_HARVESTING => 'text-bg-warning',
            self::TYPE_IRRIGATION => 'text-bg-info',
        ][$this->advisory_type] ?? 'text-bg-light';
    }

    public function severityBadgeClass(): string
    {
        return [
            self::SEVERITY_INFORMATION => 'text-bg-light',
            self::SEVERITY_LOW => 'text-bg-success',
            self::SEVERITY_MODERATE => 'text-bg-warning',
            self::SEVERITY_HIGH => 'text-bg-danger',
            self::SEVERITY_CRITICAL => 'text-bg-dark',
        ][$this->severity] ?? 'text-bg-light';
    }

    public function statusBadgeClass(): string
    {
        return [
            self::STATUS_PENDING_REVIEW => 'text-bg-warning',
            self::STATUS_APPROVED => 'text-bg-info',
            self::STATUS_PUBLISHED => 'text-bg-success',
            self::STATUS_EXPIRED => 'text-bg-secondary',
            self::STATUS_REJECTED => 'text-bg-danger',
            self::STATUS_ARCHIVED => 'text-bg-dark',
        ][$this->status] ?? 'text-bg-light';
    }

    /**
     * 2026-12-12: after a save, queue the Filipino of PAGASA and MAO text (AdvisoryTranslation). iClimate's own rule
     * text has exact Filipino and is never queued.
     */
    protected static function booted(): void
    {
        static::saved(function (self $advisory): void {
            if (! $advisory->wasChanged(['title', 'summary', 'message', 'content']) && ! $advisory->wasRecentlyCreated) {
                return;
            }
            if (! in_array($advisory->status, [self::STATUS_PUBLISHED, self::STATUS_SCHEDULED, self::STATUS_PENDING_REVIEW, self::STATUS_APPROVED], true)) {
                return;
            }
            rescue(function () use ($advisory): void {
                if (\App\Services\Advisories\AdvisoryTranslation::needsTranslation($advisory)) {
                    \App\Jobs\TranslateAdvisoryToFilipino::dispatch((int) $advisory->getKey())->afterCommit();
                }
            }, null, false);
        });
    }

    /** Title in the reader's language (Filipino when chosen; PAGASA and MAO text once translated). */
    public function localTitle(?string $locale = null): string
    {
        return \App\Services\Advisories\AdvisoryTranslation::text($this, 'title', $locale);
    }

    /** Summary in the reader's language. */
    public function localSummary(?string $locale = null): string
    {
        return \App\Services\Advisories\AdvisoryTranslation::text($this, 'summary', $locale);
    }

    /** Full message in the reader's language. */
    public function localMessage(?string $locale = null): string
    {
        return \App\Services\Advisories\AdvisoryTranslation::text($this, 'message', $locale);
    }

    public function displaySummary(): string
    {
        $raw = (string) $this->summary;
        if (str_contains($raw, 'Toggle navigation') || str_contains($raw, 'GOVPH') || str_contains($raw, 'Details from PAGASA online page:')) {
            $location = $this->target_barangay ?: 'Lian and Batangas';

            return match ($this->severity) {
                self::SEVERITY_CRITICAL => "PAGASA Alert: Heavy rainfall and flood risk in {$location}. Open canals and pause field work.",
                self::SEVERITY_HIGH => "PAGASA Warning: Moderate to heavy rain expected in {$location}. Delay spraying and drain canals.",
                self::SEVERITY_MODERATE => "PAGASA Notice: Rainshowers and thunderstorms over {$location}. Clean canals before rain arrives.",
                default => "PAGASA Update: Light to moderate rains expected in {$location}. Hold off on spraying if rain is near.",
            };
        }

        $resolved = $raw ?: (string) str($this->content)->limit(160);

        return \App\Services\Advisories\AdvisoryActionRules::toSentenceCase($resolved);
    }

    public function displayMessage(): string
    {
        $raw = (string) ($this->message ?: $this->content ?: '');
        if (str_contains($raw, 'Toggle navigation') || str_contains($raw, 'GOVPH') || str_contains($raw, 'METAR') || str_contains($raw, 'Details from PAGASA online page:')) {
            $location = $this->target_barangay ? "{$this->target_barangay}, Lian, Batangas" : 'Lian and Batangas';
            $severity = $this->severity ?: self::SEVERITY_INFORMATION;

            $situation = match ($severity) {
                self::SEVERITY_CRITICAL => 'Heavy rainfall and emergency flood threats are expected across the area.',
                self::SEVERITY_HIGH => 'Moderate to heavy rains and possible localized flooding are expected.',
                self::SEVERITY_MODERATE => 'Scattered rainshowers and localized thunderstorms are expected.',
                default => 'Light to moderate rainfall and cloudy skies are expected.',
            };

            $advice = match ($severity) {
                self::SEVERITY_CRITICAL => 'Stop all field activities immediately. Move farm tools, fertilizer, and animals to higher ground. Keep drainage canals clear.',
                self::SEVERITY_HIGH => 'Pause pesticide and fertilizer spraying. Check farm dikes and clear drainage pathways to avoid standing water.',
                self::SEVERITY_MODERATE => 'Inspect field water levels before irrigating. Postpone chemical spraying if rain is approaching.',
                default => 'Inspect field moisture before watering or fertilizing. Normal farm activities may proceed while monitoring the weather.',
            };

            return "Official PAGASA Weather Advisory for {$location}.\n\n"
                ."• Weather Situation: {$situation}\n"
                ."• Farm Guidance: {$advice}\n"
                .'• Source: PAGASA Online Weather Bulletin';
        }

        return $raw;
    }
}
