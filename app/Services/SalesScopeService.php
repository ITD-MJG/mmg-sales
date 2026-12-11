<?php

namespace App\Services;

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
}
