<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Department;
use App\Models\User;

class SalesScopeService
{
    /**
     * Sales reps whose orders this viewer may read, or null for the whole book.
     *
     * Only the Sales department carries a personal number. Marketing is capped
     * by its assigned principals instead, and every other department reads
     * company reporting, so an ownership rule there would only hide data.
     *
     * @return list<int>|null
     */
    public static function userIds(?User $user = null): ?array
    {
        $user ??= auth()->user();

        if (! $user || $user->hasGlobalVisibility() || $user->department?->name !== Department::SALES) {
            return null;
        }

        return ScopeResolver::bookUserIds($user);
    }

    /**
     * The viewer plus the reps they carry: the area for a territory role, the
     * reporting line for anyone else, and only themselves for own-record roles.
     *
     * @return list<int>
     */
    public static function ownBookUserIds(User $user): array
    {
        if ($user->hasAnyRole(Role::names(Role::ownRecordsOnly()))) {
            return [$user->id];
        }

        if ($user->hasAnyRole(Role::names(Role::territoryScoped())) && $user->territory_id) {
            return User::active()
                ->where('territory_id', $user->territory_id)
                ->pluck('id')
                ->toArray();
        }

        return array_values(array_unique([
            $user->id,
            ...$user->subordinateUserIds(),
        ]));
    }
}
