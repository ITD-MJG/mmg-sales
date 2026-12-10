<?php

namespace App\Models;

use App\Enums\Role;
use App\Traits\HasCode;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasCode, HasFactory, LogsActivity, Notifiable;

    use HasRoles {
        hasPermissionTo as protected hasPermissionToViaRoles;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnlyDirty()
            ->dontLogIfAttributesChangedOnly(['updated_at']);
    }

    protected static function booted(): void
    {
        static::creating(function (self $user): void {
            if (empty($user->password)) {
                $user->password = Hash::make('Mmg2026!');
            }
        });

        static::updating(function (self $user): void {
            if ($user->isDirty('department_id')) {
                $newDepartmentId = $user->department_id;
                $rolesToDetach = $user->roles()
                    ->whereNotNull('department_id')
                    ->where('department_id', '!=', $newDepartmentId)
                    ->pluck('id');

                if ($rolesToDetach->isNotEmpty()) {
                    $user->roles()->detach($rolesToDetach);
                }
            }
        });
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
        'department_id',
        'position_id',
        'territory_id',
        'org_unit_id',
        'manager_id',
        'sales_target',
        'target_metadata',
        'code',
        'is_active',
    ];

    protected $codeColumn = 'code';

    protected $codePrefix = 'USR';

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
            'sales_target' => 'decimal:2',
            'target_metadata' => 'array',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function territory(): BelongsTo
    {
        return $this->belongsTo(Territory::class);
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    /**
     * The unit this user leads. Scope is granted by the team you run, not by the
     * team you sit in — otherwise every rep would see their unit mates.
     */
    public function ledOrgUnit(): HasOne
    {
        return $this->hasOne(OrgUnit::class, 'leader_user_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function subordinates(): HasMany
    {
        return $this->hasMany(User::class, 'manager_id');
    }

    /** @return list<int> */
    public function subordinateUserIds(): array
    {
        $ids = [];
        $pending = [$this->id];

        while ($pending !== []) {
            $managerId = array_pop($pending);

            foreach (User::active()->where('manager_id', $managerId)->pluck('id') as $id) {
                if (! in_array($id, $ids, true)) {
                    $ids[] = $id;
                    $pending[] = $id;
                }
            }
        }

        return $ids;
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(Target::class);
    }

    /**
     * Principals this user is assigned to track (Marketing scope).
     */
    public function principals(): BelongsToMany
    {
        return $this->belongsToMany(Principal::class)->withTimestamps();
    }

    /** @return list<int> */
    public function assignedPrincipalIds(): array
    {
        return $this->assignedPrincipalIds ??= $this->principals()->pluck('principals.id')->all();
    }

    public function managesPrincipal(int|Principal $principal): bool
    {
        $id = $principal instanceof Principal ? $principal->getKey() : $principal;

        return in_array($id, $this->assignedPrincipalIds(), true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Memoized department check. Policies evaluate this per row, so avoid
     * reloading the relation for every record in a table.
     */
    private ?bool $managementDepartment = null;

    private ?bool $managementDirector = null;

    /** @var list<int>|null */
    private ?array $assignedPrincipalIds = null;

    /**
     * Whether the user belongs to the Management department.
     */
    public function isManagementDepartment(): bool
    {
        return $this->managementDepartment ??= $this->department?->name === Department::MANAGEMENT;
    }

    public function isMarketingDepartment(): bool
    {
        return $this->department?->name === Department::MARKETING;
    }

    public function isSalesOrMarketingDepartment(): bool
    {
        return in_array($this->department?->name, [Department::SALES, Department::MARKETING], true);
    }

    /**
     * Whether the user is a Director within the Management department.
     *
     * Matched on the role name containing "Director" rather than on an exact
     * role name: this role has already been renamed between
     * "Director - Management" and "Management Director", and the admin UI can
     * rewrite it again.
     */
    public function isManagementDirector(): bool
    {
        return $this->managementDirector ??= $this->isManagementDepartment()
            && $this->roles->contains(fn ($role): bool => str_contains($role->name, 'Director'));
    }

    /**
     * Whether every record is visible to this user, ignoring ownership,
     * hierarchy and territory.
     *
     * Super Admin is checked first so a Super Admin who happens to sit in the
     * Management department keeps write access.
     */
    public function hasGlobalVisibility(): bool
    {
        return $this->isSuperAdmin() || $this->isManagementDirector();
    }

    /**
     * Whether this territory-scoped manager (RSM/ASM) with a territory may act
     * on records owned by the given user. Managers without a territory fall
     * back to relationship-based checks only.
     */
    public function managesTerritoryOf(?User $owner): bool
    {
        if (! $owner || ! $this->territory_id) {
            return false;
        }

        return $this->hasAnyRole(Role::names(Role::territoryScoped()))
            && $owner->territory_id === $this->territory_id;
    }

    /**
     * A Management-department Director who is not a Super Admin.
     *
     * They see every record and may create and edit Leads and Activities, but
     * never delete: BasePolicy::before() denies the destructive abilities.
     */
    public function isGlobalViewer(): bool
    {
        return $this->isManagementDirector() && ! $this->isSuperAdmin();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('Super Admin');
    }

    /**
     * Super Admin bypasses every permission check, not just the ones that go
     * through Gate. Direct hasPermissionTo()/hasAnyPermission() calls in
     * widgets and relation managers would otherwise see the role's empty
     * permission set and deny access.
     */
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->hasPermissionToViaRoles($permission, $guardName);
    }
}
