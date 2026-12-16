<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Department;
use App\Models\User;

final class SalesSupervisorResolver
{
    public const ROLES = [
        Role::SalesSupervisorClinicalDiagnostic->value,
        Role::SalesSupervisorLifeScience->value,
        Role::AreaSalesManager->value,
    ];

    /** @var array<int, User>|null */
    private ?array $supervisorsByUnit = null;

    public function resolve(?User $sales): ?User
    {
        if ($sales === null) {
            return null;
        }

        if ($this->isSupervisor($sales)) {
            return $sales;
        }

        $unit = $sales->orgUnit;

        if ($unit === null) {
            return null;
        }

        if ($this->isSupervisor($unit->leader)) {
            return $unit->leader;
        }

        $this->supervisorsByUnit ??= $this->loadSupervisorsByUnit();

        return $this->supervisorsByUnit[$unit->id] ?? null;
    }

    public function isSupervisor(?User $user): bool
    {
        if ($user === null || $user->department?->name !== Department::SALES) {
            return false;
        }

        return $user->hasAnyRole(self::ROLES);
    }

    /**
     * @return list<int>
     */
    public function salesUserIdsFor(?int $supervisorId): array
    {
        return User::query()
            ->with(['department', 'roles', 'orgUnit.leader'])
            ->get()
            ->filter(fn (User $user): bool => $this->resolve($user)?->id === $supervisorId)
            ->modelKeys();
    }

    /**
     * @return array<int, User>
     */
    private function loadSupervisorsByUnit(): array
    {
        return User::query()
            ->whereNotNull('org_unit_id')
            ->with(['department', 'roles'])
            ->orderBy('id')
            ->get()
            ->filter(fn (User $user): bool => $this->isSupervisor($user))
            ->unique('org_unit_id')
            ->mapWithKeys(fn (User $user): array => [$user->org_unit_id => $user])
            ->all();
    }
}
