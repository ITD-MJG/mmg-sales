<?php

namespace App\Policies;

use App\Models\User;
use App\Services\ScopeResolver;

class TargetPolicy extends BasePolicy
{
    protected string $model = 'target';

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo("view_any_{$this->model}");
    }

    public function view(User $user, $model): bool
    {
        if (! $user->hasPermissionTo("view_{$this->model}")) {
            return false;
        }

        // A manager reads their book, not just their own row: the number they
        // are measured on is the sum of the reps below them.
        return $user->hasGlobalVisibility()
            || in_array($model->user_id, ScopeResolver::bookUserIds($user), true);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo("create_{$this->model}");
    }

    public function update(User $user, $model): bool
    {
        return $user->hasPermissionTo("update_{$this->model}")
            && $model->user_id === $user->id;
    }

    public function delete(User $user, $model): bool
    {
        return $user->hasPermissionTo("delete_{$this->model}")
            && $model->user_id === $user->id;
    }

    public function restore(User $user, $model): bool
    {
        return $user->hasPermissionTo("restore_{$this->model}");
    }

    public function forceDelete(User $user, $model): bool
    {
        return $user->hasPermissionTo("force_delete_{$this->model}");
    }
}
