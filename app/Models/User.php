<?php

namespace App\Models;

use App\Domain\Assistant\Reading\Concept;
use App\Domain\Signals\Signals;
use App\Domain\Signals\Users\NameListChange;
use App\Domain\Signals\Users\UserPlanGroupsChanged;
use App\Domain\Signals\Users\UserRolesChanged;
use App\Enums\TwoFactorMethod;
use App\Models\Central\SeatPermissionRule;
use App\Models\Scopes\HidesSuperAdmins;
use App\Models\Traits\HasActivities;
use App\Models\Traits\RecordsHistory;
use App\Support\AddressFormatter;
use App\Support\SeatPermissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

#[Concept(
    what: 'Iemand van het bedrijf zelf: monteur, planner of beheerder.',
    recognised_by: 'De naam.',
)]
class User extends Authenticatable
{
    use HasActivities;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;
    use RecordsHistory {
        recordHistory as private recordOwnHistory;
    }
    use SoftDeletes;

    /** Where someone lives: theirs and the user administrator's to see, nobody else's. */
    public const HOME_ADDRESS = [
        'home_address',
        'home_postal_code',
        'home_city',
    ];

    private ?bool $is_super_admin = null;

    private ?bool $is_admin = null;

    /** @var array<int, string>|null */
    private ?array $permission_names = null;

    /** @var array<int, int>|null */
    private ?array $relevant_asset_ids = null;

    /** Depth of User::withoutHistory(); above zero nothing about a user is recorded. */
    private static int $unrecorded = 0;

    protected array $activity_labels = [
        'name' => 'Naam',
        'email' => 'E-mailadres',
        'plannable' => 'Inplanbaar',
        'seat_type' => 'Soort plek',
        'home_address' => 'Huisadres',
        'home_postal_code' => 'Postcode huisadres',
        'home_city' => 'Woonplaats',
        'two_factor_methods' => 'Inloggen in twee stappen',
    ];

    /**
     * Bookkeeping of the login itself, and a column from before plan groups were
     * a list. The password is never logged: UserPasswordChanged says that it
     * changed, without it.
     */
    protected array $activity_ignore = [
        'email_verified_at',
        'user_plan_group_id',
        'two_factor_secret',
        'two_factor_confirmed_at',
        'two_factor_last_step',
    ];

    protected array $activity_formats = [
        'seat_type' => [self::class, 'seatTypeLabel'],
        'two_factor_methods' => [TwoFactorMethod::class, 'labelsOf'],
    ];

    /**
     * Whoever may change someone's profile. UserPolicy::seeHomeAddress also lets
     * a person see their own address, but an entry is read under one permission,
     * so the history of an address is for the user administrators only.
     */
    protected array $activity_permissions = [
        'home_address' => 'user.update',
        'home_postal_code' => 'user.update',
        'home_city' => 'user.update',
    ];

    /**
     * MajorLabel's own accounts stay out of sight at the customer. A user removed
     * for good, which only a super admin is, takes their held certifications
     * along: that link is a morph the database cannot cascade.
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new HidesSuperAdmins);
        static::forceDeleting(fn (User $user) => $user->certifications()->detach());
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'plannable',
        /**
         * Field or office staff. Without it here it fell away silently on
         * creation -- the form asked for it, the validation approved it and
         * everyone ended up on the default, which meant the field seats never
         * filled up.
         */
        'seat_type',
        ...self::HOME_ADDRESS,
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_last_step',
        /**
         * A user travels along on nearly every page -- planner rows, the people
         * on a work order, the author of a remark. The profile pages make it
         * visible for whoever may see it (UserPolicy::seeHomeAddress).
         */
        ...self::HOME_ADDRESS,
    ];

    /**
     * Attributes that should be appended when the model is serialized.
     *
     * @var list<string>
     */
    protected $appends = [
        'avatar',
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
            'plannable' => 'boolean',
            'two_factor_methods' => AsEnumCollection::of(TwoFactorMethod::class),
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function passkeys(): HasMany
    {
        return $this->hasMany(Passkey::class);
    }

    public function trustedDevices(): HasMany
    {
        return $this->hasMany(TrustedDevice::class);
    }

    /**
     * The ways this person may take the second step; none means the password
     * alone. A super admin never takes it, whatever is stored. A user made in
     * this request has no value read back from the column default yet.
     *
     * @return Collection<int, TwoFactorMethod>
     */
    public function twoFactorMethods(): Collection
    {
        if ($this->isSuperAdmin()) {
            return collect();
        }

        return $this->two_factor_methods ?? collect();
    }

    /** Whether the method has what it needs, or still has to be linked at the next login. */
    public function hasLinked(TwoFactorMethod $method): bool
    {
        return match ($method) {
            TwoFactorMethod::email => true,
            TwoFactorMethod::authenticator => $this->two_factor_secret !== null
                && $this->two_factor_confirmed_at !== null,
            TwoFactorMethod::passkey => $this->passkeys()->exists(),
        };
    }

    /**
     * Accessor for the user's avatar path (or URL).
     */
    public function getAvatarAttribute(): ?string
    {
        if (!$this->id) {
            return null;
        }

        $directory = "users/{$this->id}/avatar";

        if (!Storage::disk('public')->exists($directory)) {
            return null;
        }

        $files = Storage::disk('public')->files($directory);
        if (empty($files)) {
            return null;
        }

        return url("/files/avatars/{$this->id}");
    }

    /** The home address in one line, or null when it is too incomplete to find. */
    public function homeAddress(): ?string
    {
        if (blank($this->home_address) || (blank($this->home_postal_code) && blank($this->home_city))) {
            return null;
        }

        return AddressFormatter::format($this->home_address, $this->home_postal_code, $this->home_city);
    }

    /**
     * Roles assigned to this user.
     */
    public function roles()
    {
        return $this->morphToMany(Role::class, 'roleable', 'roleables')->withTimestamps();
    }

    /**
     * What this person is certified for, with the date each runs out.
     */
    public function certifications(): MorphToMany
    {
        return $this->morphToMany(Certification::class, 'certificationable')
            ->withPivot('valid_until')
            ->withTimestamps();
    }

    /** The company vehicles this person drives. */
    public function vehicles(): MorphToMany
    {
        return $this->morphedByMany(Vehicle::class, 'userable', 'userables')
            ->withPivotValue('type', Vehicle::PIVOT_TYPE)
            ->withTimestamps();
    }

    /**
     * Plan groups this user belongs to.
     */
    public function planGroups()
    {
        return $this->belongsToMany(UserPlanGroup::class, 'plan_group_user')->withTimestamps();
    }

    /**
     * Puts this person in exactly these plan groups and says which came and went.
     *
     * @param  array<int, int|string>  $group_ids
     */
    public function syncPlanGroups(array $group_ids): void
    {
        $names = fn () => $this->planGroups()->pluck('user_plan_groups.name', 'user_plan_groups.id')->all();
        $before = $names();

        $this->planGroups()->sync($group_ids);

        $groups = new NameListChange($before, $names());

        if (!$groups->isEmpty()) {
            Signals::dispatch(new UserPlanGroupsChanged($this, $groups));
        }
    }

    /**
     * Get a flat list of unique permission names for this user
     * combining permissions via roles.
     *
     * Remembered per instance, like isSuperAdmin(): a policy asks this for
     * every appointment in the planner's week. Changing the roles through
     * syncRoles(), or refresh(), forgets it.
     *
     * @return array<int,string>
     */
    public function permissionNames(): array
    {
        return $this->permission_names ??= $this->allowedBySeat(array_values(array_unique(
            $this->roles()->with('permissions:id,name')->get()
                ->flatMap(fn ($role) => $role->permissions->pluck('name'))
                ->all()
        )));
    }

    /**
     * A field seat costs less than an office seat, so it carries less: what the
     * landlord does not allow its seat type is left out, whatever the roles
     * say. Our own super admin occupies no seat and is not limited.
     *
     * @param  array<int, string>  $names
     * @return array<int, string>
     */
    private function allowedBySeat(array $names): array
    {
        return $this->isSuperAdmin() ? $names : app(SeatPermissions::class)->filter($this->seat_type, $names);
    }

    /**
     * Whether the user has the admin role.
     *
     * The super admin counts: by definition they may do everything an admin
     * may, and more. The admin role counts only on a seat that may carry it.
     */
    public function isAdmin(): bool
    {
        return $this->is_admin ??= $this->isSuperAdmin() || (
            $this->roles()->where('name', 'admin')->exists()
            && app(SeatPermissions::class)->allows($this->seat_type, SeatPermissionRule::ADMIN)
        );
    }

    /**
     * Forgets the remembered answers about roles and permissions, for code that
     * gives or takes a role and asks again on the same instance.
     */
    public function forgetPermissions(): static
    {
        $this->is_admin = null;
        $this->is_super_admin = null;
        $this->permission_names = null;
        $this->relevant_asset_ids = null;

        return $this;
    }

    public function refresh()
    {
        $this->forgetPermissions();

        return parent::refresh();
    }

    /**
     * The users occupying a seat from the subscription.
     *
     * Our own super admin does not count: that account belongs to MajorLabel
     * and the customer should not pay a seat for it. Soft deleted users already
     * fall outside the default scope.
     */
    public function scopeOccupyingSeat($query, string $seat_type)
    {
        return $query->where('seat_type', $seat_type)->withoutSuperAdmins();
    }

    /** What a seat type is called on the screen and in the trail. */
    public static function seatTypeLabel(?string $seat_type): ?string
    {
        return match ($seat_type) {
            'field' => 'Buitendienst',
            'office' => 'Binnendienst',
            default => $seat_type,
        };
    }

    /**
     * The one place that knows how to keep a super admin out of a query. The
     * global scope, the seat count and everything that comes later go through
     * here, so there is only one definition.
     */
    public function scopeWithoutSuperAdmins($query)
    {
        return $query->whereDoesntHave('roles', fn ($role) => $role->where('name', Role::SUPERADMIN));
    }

    /**
     * The users this person may read, mirroring UserPolicy: everyone but
     * MajorLabel's accounts for whoever may read users or only their names
     * (seeNames; Fields then refuses the rest of the record), and a super admin
     * everyone, as Gate::before lets them past the policy. Asked of the person
     * given, not of whoever is logged in, which the global scope goes by.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user?->isSuperAdmin()) {
            return $query->withoutGlobalScope(HidesSuperAdmins::class);
        }

        if ($user?->can('viewAny', self::class) || $user?->can('seeNames', self::class)) {
            return $query->withoutSuperAdmins();
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * MajorLabel itself, inside a customer's database.
     *
     * Remembered per instance: the global scope asks this on every query for
     * users, and that is one extra query each time for an answer that does not
     * change within a request. A ->fresh() gives a new instance and therefore a
     * new answer.
     */
    public function isSuperAdmin(): bool
    {
        return $this->is_super_admin ??= $this->roles()->where('name', Role::SUPERADMIN)->exists();
    }

    /**
     * MajorLabel's own accounts never appear in a customer's trail: they are
     * hidden from the customer everywhere else, and a line about one would give
     * them away. Asked of the database rather than of the remembered answer, so
     * a role given earlier in the same request counts -- but only once there is
     * anything to record: a login that only renews its token asks nothing.
     */
    public function recordHistory(string $action): void
    {
        if (self::$unrecorded > 0) {
            return;
        }

        if ($action === 'updated' && array_filter(array_keys($this->getChanges()), $this->shouldLogField(...)) === []) {
            return;
        }

        if ($action !== 'created' && $this->roles()->where('name', Role::SUPERADMIN)->exists()) {
            return;
        }

        $this->recordOwnHistory($action);
    }

    /**
     * Runs work on users without a line in the trail. For the landlord panel,
     * which writes MajorLabel's account into a customer's database: at the moment
     * that account is created it has no role yet, so nothing else can tell it
     * apart from one of the customer's own.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $work
     * @return TReturn
     */
    public static function withoutHistory(callable $work): mixed
    {
        self::$unrecorded++;

        try {
            return $work();
        } finally {
            self::$unrecorded--;
        }
    }

    /**
     * Gives this person exactly these roles and says which came and went. Our
     * own role is never named: the forms that call this refuse it already.
     *
     * @param  array<int, int|string>  $role_ids
     */
    public function syncRoles(array $role_ids): void
    {
        $names = fn () => $this->roles()->assignable()->pluck('roles.name', 'roles.id')->all();
        $before = $names();

        $this->roles()->sync($role_ids);
        $this->forgetPermissions();

        $roles = new NameListChange($before, $names());

        if (!$roles->isEmpty()) {
            Signals::dispatch(new UserRolesChanged($this, $roles));
        }
    }

    /**
     * Whether this permission was actually granted to this person, ignoring the
     * fact that admins are otherwise assumed to have everything.
     *
     * For anything being trialled by a named group, "admin" is the wrong bar:
     * it is a far wider set than "the people testing this", and it grows on its
     * own as people are made admins for unrelated reasons.
     */
    public function hasExplicitPermission(string $name): bool
    {
        return in_array($name, $this->permissionNames(), true);
    }

    public function hasPermission(string $name): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return in_array($name, $this->permissionNames(), true);
    }

    /**
     * Every permission from the list, not one of them. An empty list is no
     * barrier: whoever needs no permission, passes.
     *
     * @param  array<int, string>  $names
     */
    public function hasEveryPermission(array $names): bool
    {
        foreach ($names as $name) {
            if (!$this->hasPermission($name)) {
                return false;
            }
        }

        return true;
    }

    /**
     * One permission from the list is enough. An empty list grants nothing,
     * where hasEveryPermission lets everyone through.
     *
     * @param  array<int, string>  $names
     */
    public function hasAnyPermission(array $names): bool
    {
        foreach ($names as $name) {
            if ($this->hasPermission($name)) {
                return true;
            }
        }

        return false;
    }

    public function scopeCanLeadProjects($query)
    {
        return $query->holdingEveryPermission(['projects.lead']);
    }

    /**
     * Who hasEveryPermission() would let through, asked in one query: the admin
     * role on a seat that may carry it, or every one of the permissions through
     * the roles on a seat that may carry them all.
     *
     * @param  array<int, string>  $names
     */
    public function scopeHoldingEveryPermission(Builder $query, array $names): Builder
    {
        return $query->where(fn (Builder $holders) => $holders
            ->where(fn (Builder $admins) => $admins
                ->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'admin'))
                ->onSeatCarrying([SeatPermissionRule::ADMIN]))
            ->orWhere(function (Builder $holder) use ($names) {
                foreach ($names as $name) {
                    $holder->whereHas('roles.permissions', fn (Builder $permissions) => $permissions->where('name', $name));
                }

                $holder->onSeatCarrying($names);
            }));
    }

    /** @param  array<int, string>  $names */
    public function scopeOnSeatCarrying(Builder $query, array $names): Builder
    {
        return $query->where(fn (Builder $seat) => $seat
            ->whereNull('seat_type')
            ->orWhereNotIn('seat_type', app(SeatPermissions::class)->refusing($names)));
    }

    /**
     * The machines of the keuringen and storingen on the open werkbonnen this
     * person is planned for. Kept on this instance, like the permissions: the
     * machine scope asks it, and the read layer asks that inside whereHas after
     * whereHas. forgetPermissions() forgets it along with them.
     *
     * @return array<int>
     */
    public function relevantAssetIds(): array
    {
        return $this->relevant_asset_ids ??= $this->findRelevantAssetIds();
    }

    /** @return array<int> */
    private function findRelevantAssetIds(): array
    {
        $serviceorders = ServiceOrder::workedOnBy($this)
            ->with(['serviceJobs:id,service_order_id,asset_id', 'tickets:id,service_order_id,asset_id'])
            ->get();

        $asset_ids = $serviceorders->flatMap(function ($so) {
            $job_assets = $so->serviceJobs->pluck('asset_id');
            $ticket_assets = $so->tickets->pluck('asset_id');

            return $job_assets->merge($ticket_assets);
        })->unique()->values()->all();

        return $asset_ids;
    }

    public function googleCalendarIntegration()
    {
        return $this->hasOne(GoogleCalendarIntegration::class);
    }

    public function calendarGrantsOwned()
    {
        return $this->hasMany(CalendarGrant::class, 'owner_user_id');
    }

    public function calendarGrantsReceived()
    {
        return $this->hasMany(CalendarGrant::class, 'viewer_user_id');
    }

    public function unavailabilities(): HasMany
    {
        return $this->hasMany(UserUnavailability::class);
    }

    public function locationPings()
    {
        return $this->hasMany(LocationPing::class)->orderByDesc('recorded_at');
    }

    public function deviceTokens()
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function trayItems(): HasMany
    {
        return $this->hasMany(TrayItem::class);
    }

    /**
     * Not notifications(): that name belongs to the Notifiable trait, which reads
     * Laravel's own database channel and knows nothing about these.
     *
     * One action can raise several notifications within the same second, which
     * leaves created_at unable to order them; the id breaks the tie so newest
     * first means it.
     */
    public function userNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function notificationSubscriptions(): HasMany
    {
        return $this->hasMany(NotificationSubscription::class);
    }

    public function notificationMutes(): HasMany
    {
        return $this->hasMany(NotificationMute::class);
    }
}
