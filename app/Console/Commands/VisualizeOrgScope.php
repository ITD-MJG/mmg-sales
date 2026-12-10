<?php

namespace App\Console\Commands;

use App\Filament\Resources\OrgUnits\OrgUnitResource;
use App\Models\OrgUnit;
use App\Models\User;
use App\Services\OrgScopeService;
use App\Services\SalesScopeService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Renders the org tree and the refactor's phases into one standalone HTML file.
 *
 * Phase status is read from the code and the database rather than hard-coded, so the
 * page cannot claim a phase is done when it is not.
 */
class VisualizeOrgScope extends Command
{
    protected $signature = 'org:visualize {--out= : Where to write the page}';

    protected $description = 'Render the org-unit tree, the phase plan and the scope diff as an HTML page';

    public function handle(): int
    {
        $units = OrgUnit::query()
            ->with(['leader', 'position', 'department', 'territories', 'users.position'])
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $phases = $this->phases($units);
        $scopes = $this->scopes();

        $path = $this->option('out') ?: storage_path('app/org-visualizer.html');

        file_put_contents($path, $this->render($units, $phases, $scopes));

        $this->components->info(sprintf(
            '%d units, %d users. Written to %s',
            $units->count(),
            $scopes->count(),
            $path,
        ));

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, OrgUnit>  $units
     * @return list<array{key: string, title: string, detail: string, status: string}>
     */
    private function phases(Collection $units): array
    {
        $resolver = config('organization.resolver');
        $placeholders = User::query()->whereIn('id', [34, 35, 36])->where('is_active', true)->count();

        return [
            [
                'key' => '0',
                'title' => 'Reconcile the data',
                'detail' => $placeholders === 0
                    ? 'Placeholder accounts #34/#35/#36 deactivated. Reporting edges match the real org.'
                    : $placeholders.' placeholder account(s) still active — they add phantom units.',
                'status' => $placeholders === 0 ? 'done' : 'open',
            ],
            [
                'key' => '1',
                'title' => 'Schema and backfill',
                'detail' => $units->count().' units written from manager_id, territory and role.',
                'status' => $units->isNotEmpty() ? 'done' : 'open',
            ],
            [
                'key' => '2',
                'title' => 'Resolver and drift harness',
                'detail' => 'OrgScopeService answers every scope question; org:scope-diff is the gate.',
                'status' => class_exists(OrgScopeService::class) ? 'done' : 'open',
            ],
            [
                'key' => '3',
                'title' => 'Flip the resolver',
                'detail' => 'config organization.resolver = '.$resolver.'. '
                    .($resolver === 'org' ? 'Every resource now reads the tree.' : 'Every resource still reads the legacy services.'),
                'status' => $resolver === 'org' ? 'done' : 'open',
            ],
            [
                'key' => '4',
                'title' => 'Manage the tree',
                'detail' => 'Super-Admin-only Filament resource for org units.',
                'status' => class_exists(OrgUnitResource::class) ? 'done' : 'open',
            ],
            [
                'key' => '5',
                'title' => 'Retire the old edges',
                'detail' => Schema::hasColumn('users', 'manager_id')
                    ? 'users.manager_id and users.territory_id still drive legacy scope.'
                    : 'users.manager_id dropped; the tree is the only hierarchy.',
                'status' => Schema::hasColumn('users', 'manager_id') ? 'open' : 'done',
            ],
        ];
    }

    /**
     * @return Collection<int, array{user: User, before: list<int>|null, after: list<int>|null, same: bool}>
     */
    private function scopes(): Collection
    {
        return User::query()
            ->active()
            ->with('orgUnit:id,name')
            ->orderBy('id')
            ->get()
            ->map(function (User $user): array {
                $before = $user->hasGlobalVisibility() ? null : SalesScopeService::ownBookUserIds($user);
                $after = OrgScopeService::scopeUserIds($user);

                if ($before !== null) {
                    sort($before);
                }

                return [
                    'user' => $user,
                    'before' => $before,
                    'after' => $after,
                    'same' => $before === $after,
                ];
            });
    }

    /**
     * @param  Collection<int, OrgUnit>  $units
     * @param  list<array{key: string, title: string, detail: string, status: string}>  $phases
     * @param  Collection<int, array{user: User, before: list<int>|null, after: list<int>|null, same: bool}>  $scopes
     */
    private function render(Collection $units, array $phases, Collection $scopes): string
    {
        $byParent = $units->groupBy(fn (OrgUnit $unit) => $unit->parent_id ?? 0);
        $drift = $scopes->where('same', false)->count();

        return view('org-visualizer', [
            'units' => $units,
            'byParent' => $byParent,
            'phases' => $phases,
            'scopes' => $scopes,
            'drift' => $drift,
            'database' => config('database.connections.'.config('database.default').'.database'),
            'generatedAt' => now()->format('d M Y H:i'),
        ])->render();
    }
}
