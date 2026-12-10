<?php

namespace App\Services;

use App\Models\User;

/**
 * Targets belong to the rep who carries the number.
 *
 * A manager is measured by the accumulation of their book, so their own rows
 * are never summed: a book is reduced to its leaves before it is added up,
 * otherwise a supervisor with reports would be counted twice over.
 */
class TargetScopeService
{
    /**
     * The user ids whose target rows add up to this viewer's number, or null
     * when the viewer reads the whole company.
     *
     * @return list<int>|null
     */
    public static function viewerIds(?User $user = null): ?array
    {
        $user ??= auth()->user();

        if (! $user || $user->hasGlobalVisibility()) {
            return null;
        }

        return self::ownerIdsFor($user);
    }

    /**
     * The user ids whose target rows add up to this subject's number.
     *
     * @return list<int>
     */
    public static function ownerIdsFor(User $user): array
    {
        return self::leafIds(ScopeResolver::bookUserIds($user));
    }

    /**
     * Whether this user's number is derived rather than entered, i.e. they
     * carry reports of their own.
     */
    public static function isManager(User $user): bool
    {
        return $user->subordinates()->where('is_active', true)->exists();
    }

    /**
     * Drop managers from a book so each rep's target is counted exactly once.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function leafIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $ids)
            ->whereDoesntHave('subordinates', fn ($query) => $query->where('is_active', true))
            ->pluck('id')
            ->all();
    }
}
