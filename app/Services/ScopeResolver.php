<?php

namespace App\Services;

use App\Models\User;

/**
 * The single seam every scope lookup goes through.
 *
 * It exists so callers never have to know whether they are asking for "no filter"
 * or "these ids": null and an array mean different things to a whereIn(), and
 * getting that wrong silently widens visibility.
 */
class ScopeResolver
{
    /**
     * Users whose records this viewer may read, or null for "no filter at all".
     *
     * @return list<int>|null
     */
    public static function visibleUserIds(?User $user): ?array
    {
        return $user === null ? [] : OrgScopeService::scopeUserIds($user);
    }

    /**
     * The same set, never null — for callers that have to build a whereIn().
     *
     * @return list<int>
     */
    public static function bookUserIds(?User $user): array
    {
        return self::visibleUserIds($user)
            ?? User::query()->where('is_active', true)->pluck('id')->all();
    }

    /**
     * Can the viewer read a single user's records? Null viewer or target = no.
     */
    public static function canSee(?User $viewer, ?int $otherUserId): bool
    {
        if ($viewer === null || $otherUserId === null) {
            return false;
        }

        $visible = self::visibleUserIds($viewer);

        return $visible === null || in_array($otherUserId, $visible, true);
    }

    /**
     * Everyone below the viewer, never the viewer: "my team" in policies and tabs.
     *
     * @return list<int>
     */
    public static function teamUserIds(?User $user): array
    {
        $visible = self::visibleUserIds($user);

        if ($user === null || $visible === null) {
            return [];
        }

        return array_values(array_diff($visible, [$user->id]));
    }
}
