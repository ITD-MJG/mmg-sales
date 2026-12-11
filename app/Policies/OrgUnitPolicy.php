<?php

namespace App\Policies;

use App\Models\User;

/**
 * The hierarchy is the root of every permission in the app: whoever edits it can
 * grant themselves sight of anyone. Super Admin only, by explicit role — no
 * permission can be handed out that quietly opens this.
 */
class OrgUnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allowed($user);
    }

    public function view(User $user): bool
    {
        return $this->allowed($user);
    }

    public function create(User $user): bool
    {
        return $this->allowed($user);
    }

    public function update(User $user): bool
    {
        return $this->allowed($user);
    }

    public function delete(User $user): bool
    {
        return $this->allowed($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->allowed($user);
    }

    private function allowed(User $user): bool
    {
        return $user->hasRole('Super Admin');
    }
}
