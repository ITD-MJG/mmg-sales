<?php

namespace App\Services;

use App\Models\OrgUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The single answer to "which user ids can this user see".
 *
 * Resolves the team the viewer leads: that unit plus every unit beneath it, narrowed
 * by its territory tags when it has any. `null` means no filter at all.
 *
 * The unit you *lead*, never the unit you sit in — a rep belongs to their manager's
 * unit, and granting that subtree to them would hand a rep their whole team.
 *
 * Every resource contract (record ownership, lead creator/collaborator, dashboard,
 * targets) consumes this set, so territory is never re-applied to records: no
 * business table carries a territory column.
 */
class OrgScopeService
{
    /**
     * @return list<int>|null null when the viewer sees the whole company
     */
    public static function scopeUserIds(?User $viewer): ?array
    {
        if ($viewer === null) {
            return null;
        }

        // Safety net until phase 5 retires the role-based global viewers: the
        // hierarchy must never *reduce* what a Super Admin or Director can see.
        if ($viewer->hasGlobalVisibility()) {
            return null;
        }

        $unit = $viewer->ledOrgUnit;

        if ($unit === null || ! $unit->is_active) {
            return [$viewer->id];
        }

        if ($unit->see_all) {
            return null;
        }

        $unitIds = $unit->getAllDescendantIds();
        $territoryIds = $unit->territories->pluck('id')->all();

        $ids = $territoryIds === []
            ? self::idsInUnits($unitIds)
            : self::idsInUnits($unitIds, $territoryIds);

        $ids[] = $viewer->id;

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * Users whose unit belongs to a territory, following inherited tags.
     *
     * @return list<int>
     */
    public static function userIdsInTerritory(int $territoryId): array
    {
        $unitIds = array_keys(array_filter(
            OrgUnit::effectiveTerritoryMap(),
            fn (array $territoryIds): bool => in_array($territoryId, $territoryIds, true),
        ));

        if ($unitIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('org_unit_id', $unitIds)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    private static function idsInUnits(array $unitIds, array $territoryIds = []): array
    {
        $query = User::query()->active()->whereIn('org_unit_id', $unitIds);

        if ($territoryIds === []) {
            return $query->pluck('id')->all();
        }

        $keptUnits = self::unitsMatchingTerritories($unitIds, $territoryIds);

        if ($keptUnits === []) {
            return [];
        }

        return $query->whereIn('org_unit_id', $keptUnits)->pluck('id')->all();
    }

    /**
     * @param  array<int, int>  $unitIds
     * @param  array<int, int>  $territoryIds
     * @return list<int>
     */
    private static function unitsMatchingTerritories(array $unitIds, array $territoryIds): array
    {
        $units = OrgUnit::query()
            ->with('territories:id')
            ->whereIn('id', $unitIds)
            ->get()
            ->keyBy('id');

        $kept = [];

        foreach ($unitIds as $unitId) {
            $unit = $units->get($unitId);

            if ($unit === null) {
                continue;
            }

            $inherited = $unit->territories->pluck('id')->all();
            $current = $unit;

            // Walk up, but never past the viewed subtree's root: the viewer's own
            // territories are the boundary.
            while ($inherited === [] && $current->parent_id !== null && isset($units[$current->parent_id])) {
                $current = $units[$current->parent_id];
                $inherited = $current->territories->pluck('id')->all();
            }

            if (array_intersect($inherited, $territoryIds) !== []) {
                $kept[] = $unitId;
            }
        }

        return $kept;
    }

    /**
     * Does this user lead an active unit that actually holds active people?
     *
     * Leading an empty, freshly created unit does not make someone a manager yet —
     * otherwise their own target row would vanish on save.
     */
    public static function leadsTeam(User $user): bool
    {
        return self::teamUnits($user)->exists();
    }

    /**
     * Of these users, the ones who lead no team: the leaves a manager's number sums.
     *
     * @param  array<int, int>  $userIds
     * @return list<int>
     */
    public static function leafUserIds(array $userIds): array
    {
        return self::onlyLeaves(User::query()->whereIn('id', $userIds))->pluck('id')->all();
    }

    /**
     * Narrow a user query to the ones who lead no team.
     */
    public static function onlyLeaves(Builder $query): Builder
    {
        return $query->whereDoesntHave(
            'ledOrgUnit',
            fn (Builder $unit): Builder => self::scopeToActiveTeam($unit),
        );
    }

    private static function teamUnits(User $user): Builder
    {
        return OrgUnit::query()
            ->where('leader_user_id', $user->getKey())
            ->where('is_active', true)
            ->whereHas('users', fn (Builder $query) => $query->where('is_active', true));
    }

    private static function scopeToActiveTeam(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereHas('users', fn (Builder $inner) => $inner->where('is_active', true));
    }
}
