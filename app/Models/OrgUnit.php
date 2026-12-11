<?php

namespace App\Models;

use App\Traits\HasUuid;
use Database\Factories\OrgUnitFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An instance node of the reporting hierarchy: one manager's team.
 *
 * `App\Models\Position` is the rank catalogue (one row per rank, shared by everyone
 * holding it); this is the tree of actual teams, which is what scoping resolves.
 */
class OrgUnit extends Model
{
    /** @use HasFactory<OrgUnitFactory> */
    use HasFactory, HasUuid;

    protected $fillable = [
        'name',
        'position_id',
        'leader_user_id',
        'parent_id',
        'department_id',
        'see_all',
        'is_active',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'see_all' => 'boolean',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort');
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_user_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * The unit's members: the leader plus everyone reporting to them.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function territories(): BelongsToMany
    {
        return $this->belongsToMany(Territory::class, 'org_unit_territory');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * This unit's id plus the ids of every unit beneath it.
     *
     * @return array<int, int>
     */
    public function getAllDescendantIds(): array
    {
        $ids = [$this->id];

        foreach ($this->children as $child) {
            $ids = array_merge($ids, $child->getAllDescendantIds());
        }

        return $ids;
    }

    /**
     * Effective territory tags for every unit, inherited from the nearest tagged ancestor.
     *
     * One query, because the alternative is a parent walk per row in every report.
     *
     * @return array<int, list<int>> unit id => territory ids
     */
    public static function effectiveTerritoryMap(): array
    {
        $units = self::query()->with('territories:id')->get(['id', 'parent_id']);

        $own = [];
        $parent = [];

        foreach ($units as $unit) {
            $own[$unit->id] = array_map('intval', $unit->territories->modelKeys());
            $parent[$unit->id] = $unit->parent_id;
        }

        $resolve = function (int $id) use (&$resolve, $own, $parent): array {
            if ($own[$id] !== [] || $parent[$id] === null) {
                return $own[$id];
            }

            return $resolve($parent[$id]);
        };

        $map = [];

        foreach (array_keys($own) as $id) {
            $map[$id] = $resolve($id);
        }

        return $map;
    }

    /**
     * Territory ids a child unit may not hold: anything outside its parent's tags.
     *
     * An untagged parent inherits its own parent's tags, so the walk climbs until it
     * finds a tag or runs out of ancestors. An untagged root constrains nothing.
     *
     * @param  array<int, int|string>  $territoryIds
     * @return list<int> the offending ids
     */
    public static function territoriesOutsideParent(?int $parentId, array $territoryIds): array
    {
        $territoryIds = array_values(array_unique(array_map('intval', $territoryIds)));

        if ($parentId === null || $territoryIds === []) {
            return [];
        }

        $allowed = [];

        foreach (self::query()->whereKey($parentId)->with('territories:id')->get() as $parent) {
            $allowed = $parent->territories->modelKeys();
            $current = $parent;

            while ($allowed === [] && $current->parent_id !== null) {
                $current = self::query()->with('territories:id')->find($current->parent_id);

                if ($current === null) {
                    break;
                }

                $allowed = $current->territories->modelKeys();
            }
        }

        if ($allowed === []) {
            return [];
        }

        return array_values(array_diff($territoryIds, $allowed));
    }
}
