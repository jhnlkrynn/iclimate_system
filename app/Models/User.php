<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use App\Support\LianBarangays;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property string $password
 * @property bool $must_change_password
 * @property string $role
 * @property string|null $position
 * @property string|null $station_type
 * @property string|null $area_covered_ha
 * @property bool $is_mao_head
 * @property string|null $contact_number
 * @property string|null $address
 * @property string|null $barangay
 * @property string|null $avatar_path
 * @property string $status
 * @property string|null $preferred_language
 * @property string|null $ai_language
 * @property \Illuminate\Support\Carbon|null $last_active_at
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $privacy_agreed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $last_login_at
 * @property \Illuminate\Support\Carbon|null $approved_at
 * @property int|null $approved_by
 * @property string|null $rejection_reason
 * @property string|null $deleted_reason
 * @property string|null $deleted_reason_other
 * @property string|null $deleted_note_internal
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property int|null $deleted_by
 * @property string|null $status_before_delete
 * @property string|null $association_prompt_snoozed_until
 * @property int $registration_revision
 * @property \Illuminate\Support\Carbon|null $reviewed_at
 * @property int|null $reviewed_by
 * @property string|null $resubmission_note
 * @property-read \Illuminate\Database\Eloquent\Collection<int, MaoUserBarangay> $maoBarangays
 * @property-read \Illuminate\Database\Eloquent\Collection<int, FarmerAccountReview> $accountReviews
 * @property-read AssociationChairmanAssignment|null $associationChairmanAssignment
 * @property-read FarmerProfile|null $farmerProfile
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Farm> $farms
 * @property-read \Illuminate\Database\Eloquent\Collection<int, FarmerPlantingSchedule> $plantingSchedules
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PlantingAdvisory> $plantingAdvisories
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Announcement> $announcements
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Notification> $userNotifications
 * @property-read \Illuminate\Database\Eloquent\Collection<int, TyphoonSafetyResponse> $typhoonSafetyResponses
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Report> $reports
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SystemLog> $systemLogs
 * @property-read mixed $status_display
 * @property-read User|null $accountReviewer
 * @property-read User|null $approver
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $notifications
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $unreadNotifications
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $readNotifications
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Laravel\Sanctum\PersonalAccessToken> $tokens
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;   // HasApiTokens: the mobile app's sign-in token (TC-SEC-022)

    protected static function booted(): void
    {
        // The signed-in user is cached between requests; any change to a user (role, status,
        // password, profile) must be seen by their very next request.
        $forget = fn (self $user) => \App\Auth\CachedEloquentUserProvider::forget($user->getKey());

        static::saving(function (self $user): void {
            $connection = $user->getConnection();
            if (! $user->isDirty('role') || $connection->getDriverName() !== 'mysql'
                || ! in_array($user->role, self::ROLES, true)) {
                return;
            }

            // Keep registration and staff creation working before the approved schema migration runs.
            $version = \Illuminate\Support\Facades\Cache::get(\App\Support\SchemaCache::VERSION_KEY, 1);
            $type = \Illuminate\Support\Facades\Cache::remember('users-role-type:'.$connection->getName().':'.$version, 3600,
                fn () => $connection->getSchemaBuilder()->getColumnType('users', 'role'));
            if ($type === 'enum') {
                $user->attributes['role'] = $user->role === self::ROLE_MAO ? 'MAO Personnel' : 'Farmer';
            }
        });

        static::saved($forget);
        static::deleted($forget);

        // A deleted account is hidden from every user query unless asked for (User::withDeleted()).
        static::addGlobalScope(new \App\Models\Scopes\HideDeletedUsers);

        // "Your iClimate account is approved": whenever a waiting or rejected account becomes Active (Farmer Approvals,
        // or IT setting the status on the Users page). Restoring a deleted account sends its own email instead.
        static::saved(function (self $user): void {
            if ($user->wasChanged('status') && in_array($user->status, [self::STATUS_ACTIVE, self::STATUS_APPROVED], true)
                && in_array($user->getOriginal('status'), [self::STATUS_PENDING, self::STATUS_REJECTED], true)) {
                $user->getConnection()->afterCommit(fn () => rescue(fn () => \App\Services\Accounts\AccountEmails::approved($user), null, true));
            }
        });
        // Panel revision 4.4: a changed MAO account refreshes the cached coverage and "Your MAO personnel" cards.
        static::saved(function (self $user): void {
            if ($user->role === self::ROLE_MAO || $user->getOriginal('role') === self::ROLE_MAO) {
                self::forgetMaoPersonnel();
            }
        });
    }

    public const ROLE_FARMER = 'farmer';

    public const ROLE_MAO = 'mao';

    public const ROLES = [self::ROLE_FARMER, self::ROLE_MAO];

    public const AI_LANGUAGE_EN = 'en';

    public const AI_LANGUAGE_TL = 'tl';

    public const STATUS_ACTIVE = 'Active';

    public const STATUS_APPROVED = 'Approved';

    public const STATUS_INACTIVE = 'Inactive';

    // Manuscript – Naicel (2026-10-08): a farmer sign-up waits for MAO approval (config iclimate.farmer_approval).
    public const STATUS_PENDING = 'Pending';

    public const STATUS_REJECTED = 'Rejected';

    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_APPROVED, self::STATUS_INACTIVE, self::STATUS_PENDING, self::STATUS_REJECTED];

    /**
     * A closed account (App\Services\Accounts\AccountDeletion). Not one of STATUSES: it is never picked on the edit
     * form, only set by deleting and undone by restoring. Hidden from every user query (Scopes\HideDeletedUsers).
     */
    public const STATUS_DELETED = 'Deleted';

    /** Every user, deleted accounts included (the query starts without Scopes\HideDeletedUsers). */
    public static function withDeleted(): \Illuminate\Database\Eloquent\Builder
    {
        return static::query()->withoutGlobalScope(\App\Models\Scopes\HideDeletedUsers::class);
    }

    public function isDeleted(): bool
    {
        return $this->status === self::STATUS_DELETED;
    }

    /** IT can still restore it (deleted within config user_deletion.restore_days). */
    public function canBeRestored(): bool
    {
        return $this->isDeleted() && $this->deleted_at !== null
            && $this->deleted_at->greaterThanOrEqualTo(now()->subDays((int) config('user_deletion.restore_days', 30)));
    }

    /** "Deleted", or "Deceased" for an account closed for that reason (the Users list's Status column). */
    public function getStatusDisplayAttribute(): ?string
    {
        if ($this->isDeleted()) {
            return $this->deleted_reason === 'deceased' ? 'Deceased' : self::STATUS_DELETED;
        }

        return $this->status;
    }

    /** The account's saved language for its emails and the deleted-account panel: en or fil. */
    public function mailLocale(): string
    {
        $saved = $this->getAttribute('preferred_language');

        return \App\Support\FarmerLanguage::isSupported($saved) ? $saved : \App\Support\FarmerLanguage::DEFAULT;
    }

    /** What a person who cannot sign in is told, by account status. */
    public static function signInRefusal(?string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => 'Your account is waiting for approval by the Municipal Agriculture Office. You can log in once it is approved.',
            self::STATUS_REJECTED => 'Your registration was not approved by the Municipal Agriculture Office. Please visit or contact the office.',
            default => 'This account is inactive. Please contact the administrator.',
        };
    }
    // End Manuscript – Naicel

    public const ONLINE_WINDOW_MINUTES = 2;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'contact_number',
        'address',
        'barangay',
        'status',
        'ai_language',
        // Panel revision 4.4: MAO personnel details.
        'position',
        'station_type',
        'area_covered_ha',
        'is_mao_head',
        'must_change_password',
        'privacy_agreed_at',
    ];

    // ------------------------------------------------------------ Panel revision 4.4: MAO personnel

    public const STATION_MUNICIPAL = 'Municipal';

    public const STATION_PROVINCIAL_PAID = 'Provincial Paid';

    public const STATION_TYPES = [self::STATION_MUNICIPAL, self::STATION_PROVINCIAL_PAID];

    /** The barangays (or sitios) this MAO user covers. */
    public function maoBarangays(): HasMany
    {
        return $this->hasMany(MaoUserBarangay::class)->orderBy('barangay');
    }

    public static function canonicalRole(?string $role): ?string
    {
        return match ($role) {
            'Farmer', 'Association Chairman', 'association_chairman' => self::ROLE_FARMER,
            'MAO Personnel', 'MAO Staff' => self::ROLE_MAO,
            default => $role,
        };
    }

    public static function storedRoleValues(string $role): array
    {
        return match (self::canonicalRole($role)) {
            self::ROLE_FARMER => ['farmer', 'Farmer', 'Association Chairman', 'association_chairman'],
            self::ROLE_MAO => ['mao', 'MAO Personnel', 'MAO Staff'],
            default => [$role],
        };
    }

    public function getRoleAttribute(?string $value): ?string
    {
        return self::canonicalRole($value);
    }

    public function newEloquentBuilder($query): \App\Models\Builders\UserBuilder
    {
        return new \App\Models\Builders\UserBuilder($query);
    }

    public function hasApplicationAccess(): bool
    {
        return $this->deleted_at === null
            && ! $this->isDeleted()
            && in_array($this->status, [self::STATUS_ACTIVE, self::STATUS_APPROVED], true)
            && in_array($this->role, self::ROLES, true);
    }

    public function accountReviews(): HasMany
    {
        return $this->hasMany(FarmerAccountReview::class)->latest('id');
    }

    public function accountReviewer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'reviewed_by')->withoutGlobalScope(\App\Models\Scopes\HideDeletedUsers::class);
    }

    public function approver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'approved_by')->withoutGlobalScope(\App\Models\Scopes\HideDeletedUsers::class);
    }

    public function applicationStatus(): string
    {
        return $this->role === self::ROLE_FARMER && $this->status === self::STATUS_ACTIVE ? self::STATUS_APPROVED : (string) $this->status;
    }

    public function isMao(): bool
    {
        return $this->role === self::ROLE_MAO;
    }

    public function isAssociationChairman(): bool
    {
        // Before the association tables are migrated nobody can be a chairman (every Farmer page asks this in the sidebar).
        return $this->role === self::ROLE_FARMER && $this->hasApplicationAccess()
            && \App\Support\SchemaCache::hasTable('association_chairman_assignments')
            && $this->associationChairmanAssignment()->exists();
    }

    public function associationChairmanAssignment(): HasOne
    {
        return $this->hasOne(AssociationChairmanAssignment::class)->where('status', AssociationChairmanAssignment::STATUS_ACTIVE);
    }

    /** The Municipal Agriculturist: municipality-wide data, MAO account management, every MAO user's activity log. */
    public function isMaoHead(): bool
    {
        return $this->isMao() && (bool) $this->is_mao_head;
    }

    /**
     * Official barangay names this MAO user is assigned to. Empty for the head (who covers all of Lian) and for an
     * MAO account that has no assignment yet.
     *
     * @return array<int, string>
     */
    public function coveredBarangays(): array
    {
        return array_values(array_unique(array_column($this->maoAssignments(), 'barangay')));
    }

    /** "Kapito, Malaruhatan, Bungahan, San Diego", or "All barangays of Lian" for the head. */
    public function coverageLabel(): string
    {
        // Municipal MAO/IT views are intentionally unassigned: an empty
        // assignment list means municipality-wide coverage, not no coverage.
        if ($this->isMaoHead() || ($this->isMao() && $this->coveredBarangays() === [])) {
            return 'All barangays (Lian)';
        }
        $labels = array_map(fn (array $a): string => $a['sitio'] ? $a['sitio'].' ('.$a['barangay'].')' : $a['barangay'], $this->maoAssignments());

        return $labels === [] ? 'No barangay assigned yet' : implode(', ', $labels);
    }

    /** @var array<string, array<int, array{barangay: string, sitio: ?string}>> this process's copies, by cache key */
    private static array $maoAssignmentsMemo = [];

    /**
     * The barangays (and sitios) this MAO user covers, read once and kept in the cache (every MAO page shows them), so a
     * page costs no query for it. Dropped whenever an assignment changes (MaoUserBarangay events).
     *
     * @return array<int, array{barangay: string, sitio: ?string}>
     */
    public function maoAssignments(): array
    {
        if (! $this->isMao() || ! \App\Support\SchemaCache::hasTable('mao_user_barangays')) {
            return [];
        }
        if ($this->relationLoaded('maoBarangays')) {
            return $this->maoBarangays->map(fn (MaoUserBarangay $b): array => ['barangay' => $b->barangay, 'sitio' => $b->sitio])->values()->all();
        }

        $key = self::maoAssignmentsKey((int) $this->getKey());

        return self::$maoAssignmentsMemo[$key] ??= \Illuminate\Support\Facades\Cache::remember(
            $key,
            now()->addMinutes(30),
            fn (): array => MaoUserBarangay::query()->where('user_id', $this->getKey())->orderBy('barangay')
                ->get(['barangay', 'sitio'])->map(fn (MaoUserBarangay $b): array => ['barangay' => $b->barangay, 'sitio' => $b->sitio])->all(),
        );
    }

    public static function maoAssignmentsKey(int $userId): string
    {
        return 'mao-assignments:'.$userId.':v'.self::maoPersonnelVersion();
    }

    /** Bumped whenever an MAO account or an assignment changes: every cached coverage and contact list is then rebuilt. */
    public static function maoPersonnelVersion(): int
    {
        return (int) \Illuminate\Support\Facades\Cache::get('mao-personnel-version', 1);
    }

    public static function forgetMaoPersonnel(): void
    {
        // This process's copies go too: after a cache flush the version starts again at 1, so an old copy could
        // otherwise be read back under a new key (an assigned MAO user then saw all of Lian).
        self::$maoAssignmentsMemo = [];
        \Illuminate\Support\Facades\Cache::forever('mao-personnel-version', self::maoPersonnelVersion() + 1);
    }

    /**
     * The farmer's "Your MAO personnel" card: names, positions and numbers of the staff covering the barangay (and the
     * Municipal Agriculturist), cached so the farmer's pages cost no query for it.
     *
     * @return array{people: array<int, array{name: string, position: string, contact: ?string}>, head: ?array{name: string, position: string}}
     */
    public static function maoContactsFor(?string $barangay, ?string $sitio = null): array
    {
        $name = LianBarangays::canonicalName($barangay);
        if ($name === null) {
            return ['people' => [], 'head' => null];
        }

        return \Illuminate\Support\Facades\Cache::remember('mao-contacts:'.md5($name.'|'.$sitio).':v'.self::maoPersonnelVersion(), now()->addMinutes(30), function () use ($name, $sitio): array {
            $head = self::maoHead();

            return [
                'people' => self::maoPersonnelFor($name, $sitio)->map(fn (self $u): array => ['name' => $u->name, 'position' => $u->positionLabel(), 'contact' => $u->contact_number])->all(),
                'head' => $head ? ['name' => $head->name, 'position' => $head->positionLabel()] : null,
            ];
        });
    }

    /** The position, or the role when an account has none ("MAO Personnel"). */
    public function positionLabel(): string
    {
        return filled($this->position) ? (string) $this->position : $this->roleLabel();
    }

    /** "Jean L. Laviste – Agricultural Technologist". */
    public function maoTitle(): string
    {
        return $this->name.' – '.$this->positionLabel();
    }

    /**
     * The MAO personnel assigned to a barangay (and sitio, when given), field staff first. The Municipal Agriculturist
     * is not listed here; the farmer page names them separately.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function maoPersonnelFor(?string $barangay, ?string $sitio = null): \Illuminate\Support\Collection
    {
        $name = LianBarangays::canonicalName($barangay);
        if ($name === null || ! \App\Support\SchemaCache::hasTable('mao_user_barangays')) {
            return collect();
        }

        $assignments = MaoUserBarangay::query()->with('user')->where('barangay', $name)->get()
            ->filter(fn (MaoUserBarangay $a): bool => $a->user && $a->user->isMao() && $a->user->status === self::STATUS_ACTIVE);

        // A sitio-specific assignment wins for a farmer in that sitio; otherwise the whole-barangay assignment.
        $matching = $sitio ? $assignments->filter(fn (MaoUserBarangay $a): bool => $a->sitio && strcasecmp($a->sitio, $sitio) === 0) : collect();
        if ($matching->isEmpty()) {
            $matching = $assignments->filter(fn (MaoUserBarangay $a): bool => $a->sitio === null);
        }

        return $matching->map(fn (MaoUserBarangay $a): self => $a->user)->unique('id')->values();
    }

    /** "Admin" for the Municipal Agriculturist, "MAO" for the other MAO personnel. */
    public function maoRoleLabel(): string
    {
        return $this->isMaoHead() ? 'Admin' : 'MAO';
    }

    /**
     * A new MAO account's e-mail: first and last name, lower case, letters only, at the configured domain
     * ("Juan Dela Cruz" → juandelacruz@gmail.com). When it is taken, 2, 3 … is added (juandelacruz2@gmail.com).
     * A middle initial ("Jean L. Laviste") is left out.
     */
    public static function suggestMaoEmail(string $fullName, ?string $domain = null, ?int $ignoreId = null): string
    {
        $parts = preg_split('/\s+/', trim($fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $parts = array_values(array_filter($parts, fn (string $p): bool => ! preg_match('/^[A-Za-z]\.?$/', $p)));   // drop initials
        $first = $parts[0] ?? 'mao';
        $last = count($parts) > 1 ? implode('', array_slice($parts, 1)) : '';
        $clean = fn (string $v): string => preg_replace('/[^a-z]/', '', strtolower(\Illuminate\Support\Str::ascii($v)));
        $local = $clean($first).$clean($last) ?: 'mao';
        $domain = $domain ?? (string) config('iclimate.mao_email_domain', 'gmail.com');

        $email = $local.'@'.$domain;
        for ($n = 2; self::query()->where('email', $email)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $n++) {
            $email = $local.$n.'@'.$domain;
        }

        return $email;
    }

    /** The Municipal Agriculturist's account, when one is set. */
    public static function maoHead(): ?self
    {
        return \App\Support\SchemaCache::hasColumn('users', 'is_mao_head')
            ? self::query()->where('role', self::ROLE_MAO)->where('is_mao_head', true)->where('status', self::STATUS_ACTIVE)->first()
            : null;
    }

    // ------------------------------------------------------------ end panel revision 4.4

    public function farmerProfile(): HasOne
    {
        return $this->hasOne(FarmerProfile::class);
    }

    /** Every farm this farmer owns or manages (archived ones too; use ->active()). */
    public function farms(): HasMany
    {
        return $this->hasMany(Farm::class);
    }

    /**
     * The farmer's Lian barangay without guessing ambiguous values. For the signed-in farmer it is the barangay of the
     * farm they are viewing (App\Support\ActiveFarm), so the Home, Heat Map, advisories, forecast and Climora all
     * follow the farm picked in the My Farm selector; anyone else reading it (MAO lists, notices) gets the primary
     * farm's barangay, which the profile mirrors.
     */
    public function registeredBarangay(): ?string
    {
        if ($this->role === self::ROLE_FARMER && (int) auth()->id() === (int) $this->getKey()
            && ($farm = \App\Support\ActiveFarm::current($this)) !== null && ($farmBarangay = LianBarangays::canonicalName($farm->barangay)) !== null) {
            return $farmBarangay;
        }

        $profileValue = $this->farmerProfile?->barangay;
        if (is_string($profileValue) && trim($profileValue) !== '') {
            // A present but ambiguous profile value is a genuine data-quality
            // gap; never fall back to a different account value and silently
            // highlight the wrong barangay.
            return LianBarangays::canonicalName($profileValue);
        }

        return LianBarangays::canonicalName($this->barangay);
    }

    public function plantingSchedules(): HasMany
    {
        return $this->hasMany(FarmerPlantingSchedule::class);
    }

    public function isOnline(): bool
    {
        return (bool) $this->last_active_at?->gt(now()->subMinutes(self::ONLINE_WINDOW_MINUTES));
    }

    public function plantingAdvisories(): HasMany
    {
        return $this->hasMany(PlantingAdvisory::class, 'posted_by');
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'posted_by');
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function typhoonSafetyResponses(): HasMany
    {
        return $this->hasMany(TyphoonSafetyResponse::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'generated_by');
    }

    public function systemLogs(): HasMany
    {
        return $this->hasMany(SystemLog::class);
    }

    /** Accounts older than a day that have never logged in nor been used (no login entry, no recorded activity). */
    public function scopeNeverLoggedIn(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereNull('users.last_active_at')->where('users.created_at', '<', now()->subDay())
            ->whereRaw("NOT EXISTS (SELECT 1 FROM system_logs sl WHERE sl.user_id = users.id AND LOWER(sl.action) IN ('user login', 'login'))");
    }

    /** Human-readable labels for the supported application roles. */
    public static function labelForRole(?string $role): string
    {
        return match (self::canonicalRole($role)) {
            self::ROLE_FARMER => 'Farmer',
            self::ROLE_MAO => 'MAO Staff',
            default => 'Closed legacy role',
        };
    }

    public function roleLabel(): string
    {
        return self::labelForRole($this->role);
    }

    /** Given names only, for greetings: a three-part name drops the last word (John Luke Reynon becomes John Luke). */
    public function greetingName(): string
    {
        $clean = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', trim((string) $this->name)));
        $parts = preg_split('/\s+/', $clean !== '' ? $clean : trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // A family name can be two words ("Dela Cruz", "De Leon", "San Jose"): both are left out of the greeting.
        if (count($parts) >= 3 && in_array(strtolower($parts[count($parts) - 2]), ['de', 'del', 'dela', 'delos', 'la', 'los', 'san', 'santa', 'santo', 'sta.', 'sto.'], true)) {
            array_pop($parts);
            if (count($parts) >= 3 && in_array(strtolower($parts[count($parts) - 2]), ['de'], true)) {
                array_pop($parts);                                      // "De La Cruz", "De Los Santos"
            }
        }

        return match (true) {
            count($parts) >= 3 => implode(' ', array_slice($parts, 0, -1)),
            count($parts) === 2 => $parts[0],
            default => $parts[0] ?? __('farmer.farmer'),
        };
    }

    /** Public address of the profile photo, or null when the account has none. */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->avatar_path) : null;
    }

    /** One- or two-letter initials from the user's name (first + last, or one letter for a single name). */
    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($parts) || $parts === []) {
            return 'U';
        }

        $first = mb_substr($parts[0], 0, 1, 'UTF-8');
        if (count($parts) === 1) {
            return mb_strtoupper($first, 'UTF-8');
        }

        $last = mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8');

        return mb_strtoupper($first.$last, 'UTF-8');
    }

    public function aiLanguageCode(): ?string
    {
        return match ($this->ai_language) {
            self::AI_LANGUAGE_EN, 'English' => self::AI_LANGUAGE_EN,
            self::AI_LANGUAGE_TL, 'Tagalog' => self::AI_LANGUAGE_TL,
            default => null,
        };
    }

    public function dashboardRoute(): string
    {
        return match ($this->role) {
            self::ROLE_MAO => 'mao.dashboard',
            default => 'farmer.dashboard',
        };
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'deleted_note_internal',   // IT only, never in JSON
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_active_at' => 'datetime',
            // Manuscript – Naicel
            'last_login_at' => 'datetime',
            'approved_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'registration_revision' => 'integer',
            // Panel revision 4.4
            'area_covered_ha' => 'decimal:2',
            'is_mao_head' => 'boolean',
            'must_change_password' => 'boolean',
            'deleted_at' => 'datetime',
            'privacy_agreed_at' => 'datetime',
        ];
    }
}
