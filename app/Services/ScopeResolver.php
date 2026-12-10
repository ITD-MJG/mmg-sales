<?php

namespace App\Services;

use App\Models\User;

/**
 * The one switch between the legacy hierarchy and the org-unit tree.
 *
 * Every scope decision in the app funnels through these two methods, so flipping
 * `organization.resolver` to `org` moves the whole app at once and flipping it back
 * reverts the deploy. Nothing else should read the config key.
 */
class ScopeResolver
{
    public static function usesOrgTree(): bool
    {
        return config('organization.resolver') === 'org';
    }

    /**
     * @return list<int>|null null means "everything, apply no filter"
     */
    public static function visibleUserIds(?User $user): ?array
    {
        if ($user === null || $user->hasGlobalVisibility()) {
            return null;
        }

        return self::usesOrgTree()
            ? OrgScopeService::scopeUserIds($user)
            : SalesScopeService::ownBookUserIds($user);
    }

    /**
     * The same set, but never null: callers here index concrete ids.
     *
     * A `see_all` unit is the only way the tree returns null for a non-global user,
     * and it means the whole company, so it resolves to every active user.
     *
     * @return list<int>
     */
    public static function bookUserIds(User $user): array
    {
        if (! self::usesOrgTree()) {
            return SalesScopeService::ownBookUserIds($user);
        }

        return OrgScopeService::scopeUserIds($user)
            ?? User::query()->active()->pluck('id')->all();
    }
}
