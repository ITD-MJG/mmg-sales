<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\OrgUnit;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns the current reporting data (users.manager_id + users.territory_id + role)
 * into org_units. Dry run by default; --force writes.
 *
 * A unit is one manager's team: the leader plus their direct reports, hanging off
 * the unit of the nearest leader above them. Depth is free, so a territory whose
 * reps report straight to the RSM and one that interposes an ASM both come out right.
 */
class BackfillOrgUnits extends Command
{
    protected $signature = 'org:backfill-units
                            {--force : Write the units instead of printing the plan}';

    protected $description = 'Build the org-unit tree from manager_id, territory_id and role data';

    /**
     * @var Collection<int, User>
     */
    private Collection $users;

    /**
     * @var array<int, User>
     */
    private array $byId = [];

    /**
     * @var array<int, int>
     */
    private array $leaderIds = [];

    public function handle(): int
    {
        $this->users = User::query()
            ->active()
            ->with(['position', 'territory', 'roles'])
            ->orderBy('id')
            ->get();

        $this->byId = $this->users->keyBy('id')->all();
        $this->leaderIds = $this->resolveLeaderIds();

        $plan = $this->buildPlan();

        if ($plan === []) {
            $this->components->warn('No leaders found: every active user is reportless and holds no territory role.');

            return self::SUCCESS;
        }

        $this->renderPlan($plan);

        if (! $this->option('force')) {
            $this->newLine();
            $this->components->info('Dry run. Re-run with --force to write these units.');

            return self::SUCCESS;
        }

        $this->write($plan);

        $this->newLine();
        $this->components->info(sprintf('Wrote %d org units.', count($plan)));

        return self::SUCCESS;
    }

    /**
     * A leader is anyone with active reports, or anyone holding a territory-scoped
     * role — the second case keeps a freshly created ASM/RSM in the tree before
     * their reps are attached.
     *
     * @return array<int, int>
     */
    private function resolveLeaderIds(): array
    {
        $territoryRoles = Role::names(Role::territoryScoped());
        $reportingIds = $this->users
            ->whereNotNull('manager_id')
            ->pluck('manager_id')
            ->unique()
            ->all();

        $leaders = [];

        foreach ($this->users as $user) {
            $hasReports = in_array($user->id, $reportingIds, true);
            $territoryRole = $user->roles->pluck('name')->intersect($territoryRoles)->isNotEmpty();

            if ($hasReports || $territoryRole) {
                $leaders[] = $user->id;
            }
        }

        return $leaders;
    }

    /**
     * @return array<int, array{name: string, parent: ?int, members: array<int, int>, territories: array<int, int>, see_all: bool, position_id: ?int, department_id: ?int, territory: ?string, sort: int}>
     */
    private function buildPlan(): array
    {
        $rootId = $this->resolveRootId();

        $plan = [];

        foreach ($this->leaderIds as $leaderId) {
            $leader = $this->byId[$leaderId];
            $isRoot = $leaderId === $rootId;

            $plan[$leaderId] = [
                'name' => $isRoot
                    ? (string) config('organization.root_unit_name', 'Sales Division')
                    : $this->unitName($leader),
                'parent' => $isRoot ? null : ($this->nearestLeaderId($leader) ?? $rootId),
                'members' => [],
                'territories' => $leader->territory_id === null ? [] : [$leader->territory_id],
                'see_all' => $isRoot,
                'position_id' => $leader->position_id,
                'department_id' => $leader->department_id,
                'territory' => $leader->territory?->name,
                'sort' => 0,
            ];
        }

        foreach ($this->users as $user) {
            if (in_array($user->id, $this->leaderIds, true)) {
                $plan[$user->id]['members'][] = $user->id;

                continue;
            }

            $leaderId = $this->nearestLeaderId($user);

            if ($leaderId !== null && isset($plan[$leaderId])) {
                $plan[$leaderId]['members'][] = $user->id;
            }
        }

        $sort = 0;

        foreach ($plan as $leaderId => $unit) {
            $plan[$leaderId]['sort'] = $sort++;
        }

        return $plan;
    }

    private function resolveRootId(): ?int
    {
        $roots = array_values(array_filter(
            $this->leaderIds,
            fn (int $id): bool => $this->nearestLeaderId($this->byId[$id]) === null,
        ));

        if (count($roots) <= 1) {
            return $roots[0] ?? null;
        }

        // Several unmanaged leaders: the one with the deepest book owns the root,
        // the rest are attached beneath it so the resolver has a single entry point.
        usort($roots, fn (int $a, int $b): int => count($this->byId[$b]->subordinateUserIds()) <=> count($this->byId[$a]->subordinateUserIds()));

        return $roots[0];
    }

    private function nearestLeaderId(User $user): ?int
    {
        $seen = [];
        $current = $user;

        while ($current->manager_id !== null && ! isset($seen[$current->id])) {
            $seen[$current->id] = true;

            $manager = $this->byId[$current->manager_id] ?? null;

            if ($manager === null) {
                return null;
            }

            if (in_array($manager->id, $this->leaderIds, true)) {
                return $manager->id;
            }

            $current = $manager;
        }

        return null;
    }

    private function unitName(User $leader): string
    {
        $name = $leader->position?->name ?? 'Unit';

        if ($leader->territory?->name !== null) {
            $name .= ' '.$leader->territory->name;
        } elseif ($leader->name !== '') {
            $name .= ' '.Str::of($leader->name)->explode(' ')->first();
        }

        return trim($name);
    }

    /**
     * @param  array<int, array{name: string, parent: ?int, members: array<int, int>, territories: array<int, int>, see_all: bool, position_id: ?int, department_id: ?int, territory: ?string, sort: int}>  $plan
     */
    private function renderPlan(array $plan): void
    {
        $children = [];

        foreach ($plan as $leaderId => $unit) {
            $children[$unit['parent'] ?? 0][] = $leaderId;
        }

        $render = function (int $leaderId, string $prefix) use (&$render, $children, $plan): void {
            $unit = $plan[$leaderId];
            $leader = $this->byId[$leaderId];

            $suffix = collect([
                $unit['see_all'] ? 'see all' : null,
                $unit['territory'] !== null ? 'territories: '.$unit['territory'] : null,
                'members: '.$this->memberList($unit['members']),
            ])->filter()->implode('  ');

            $this->line(sprintf('%s%s  [%s]  %s', $prefix, $unit['name'], $leader->name, $suffix));

            foreach ($children[$leaderId] ?? [] as $childId) {
                $render($childId, $prefix.'  ');
            }
        };

        foreach ($children[0] ?? [] as $rootId) {
            $render($rootId, '');
        }

        $assigned = collect($plan)->flatMap(fn (array $unit): array => $unit['members'])->unique();
        $unassigned = $this->users->reject(fn (User $user): bool => $assigned->contains($user->id));

        $this->newLine();
        $this->line(sprintf('Assigned: %d of %d active users.', $assigned->count(), $this->users->count()));

        if ($unassigned->isNotEmpty()) {
            $this->line('Unassigned: '.$unassigned->map(fn (User $user): string => "#{$user->id} {$user->name}")->implode(', '));
        }
    }

    /**
     * @param  array<int, int>  $memberIds
     */
    private function memberList(array $memberIds): string
    {
        if ($memberIds === []) {
            return 'none';
        }

        return implode(', ', array_map(
            fn (int $id): string => (string) ($this->byId[$id]->name ?? $id),
            $memberIds,
        ));
    }

    /**
     * @param  array<int, array{name: string, parent: ?int, members: array<int, int>, territories: array<int, int>, see_all: bool, position_id: ?int, department_id: ?int, territory: ?string, sort: int}>  $plan
     */
    private function write(array $plan): void
    {
        DB::transaction(function () use ($plan): void {
            User::query()->whereNotNull('org_unit_id')->update(['org_unit_id' => null]);

            $units = [];

            foreach ($plan as $leaderId => $unit) {
                $units[$leaderId] = OrgUnit::query()->updateOrCreate(
                    ['leader_user_id' => $leaderId],
                    [
                        'name' => $unit['name'],
                        'position_id' => $unit['position_id'],
                        'department_id' => $unit['department_id'],
                        'see_all' => $unit['see_all'],
                        'is_active' => true,
                        'sort' => $unit['sort'],
                    ],
                );
            }

            foreach ($plan as $leaderId => $unit) {
                // Parents are linked in a second pass: a leader's unit may be
                // created after its children.
                $units[$leaderId]->forceFill([
                    'parent_id' => $unit['parent'] === null ? null : $units[$unit['parent']]->id,
                ])->save();

                $units[$leaderId]->territories()->sync($unit['territories']);

                if ($unit['members'] !== []) {
                    User::query()->whereKey($unit['members'])->update(['org_unit_id' => $units[$leaderId]->id]);
                }
            }
        });
    }
}
