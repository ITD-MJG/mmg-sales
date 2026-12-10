<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\OrgScopeService;
use App\Services\SalesScopeService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * The gate before the resolver flips.
 *
 * Compares, per active user, what the legacy reporting/territory resolver returns with
 * what the org-unit tree returns. Any difference is either a phase-0 data error or a
 * behaviour change that needs a decision — never something to wave through.
 */
class DiffOrgScope extends Command
{
    protected $signature = 'org:scope-diff
        {--user= : Diff a single user id instead of everyone}
        {--verbose-list : Print every user id each side returns}';

    protected $description = 'Compare the legacy scope resolver with the org-unit tree for each user';

    public function handle(): int
    {
        $users = User::query()
            ->active()
            ->with('orgUnit:id,name,see_all')
            ->when($this->option('user'), fn ($query, $id) => $query->whereKey($id))
            ->orderBy('id')
            ->get();

        if ($users->isEmpty()) {
            $this->components->error('No active users matched.');

            return self::FAILURE;
        }

        $mismatches = [];

        foreach ($users as $user) {
            $legacy = $this->legacyScope($user);
            $org = OrgScopeService::scopeUserIds($user);

            if ($this->sameScope($legacy, $org)) {
                if ($this->option('verbose-list')) {
                    $this->line(sprintf('  ok   #%d %s', $user->id, $user->name));
                }

                continue;
            }

            $mismatches[$user->id] = [$user, $legacy, $org];
        }

        $this->newLine();
        $this->components->info(sprintf(
            '%d users checked, %d match, %d differ.',
            $users->count(),
            $users->count() - count($mismatches),
            count($mismatches),
        ));

        if ($mismatches === []) {
            $this->components->info('The org tree resolves the same scope as today.');

            return self::SUCCESS;
        }

        $this->report($mismatches);

        return self::FAILURE;
    }

    /**
     * Mirrors HasVisibilityScope::visibleUserIds(), the contract every resource uses.
     *
     * @return list<int>|null
     */
    private function legacyScope(User $user): ?array
    {
        if ($user->hasGlobalVisibility()) {
            return null;
        }

        $ids = SalesScopeService::ownBookUserIds($user);
        sort($ids);

        return $ids;
    }

    /**
     * @param  list<int>|null  $legacy
     * @param  list<int>|null  $org
     */
    private function sameScope(?array $legacy, ?array $org): bool
    {
        return $legacy === $org;
    }

    /**
     * @param  array<int, array{0: User, 1: list<int>|null, 2: list<int>|null}>  $mismatches
     */
    private function report(array $mismatches): void
    {
        $names = User::query()
            ->whereIn('id', collect($mismatches)->flatMap(
                fn (array $row) => array_merge($row[1] ?? [], $row[2] ?? []),
            )->unique()->all())
            ->pluck('name', 'id');

        $this->newLine();
        $this->components->warn('Users whose scope would change:');

        $rows = [];

        foreach ($mismatches as $id => [$user, $legacy, $org]) {
            $rows[] = [
                '#'.$id.' '.$user->name,
                $legacy === null ? 'all' : (string) count($legacy),
                $org === null ? 'all' : (string) count($org),
                $this->describe($this->lost($legacy, $org), $names),
                $this->describe($this->gained($legacy, $org), $names),
            ];
        }

        $this->table(['User', 'Before', 'After', 'Would lose', 'Would gain'], $rows);

        if ($this->option('verbose-list')) {
            foreach ($mismatches as $id => [$user, $legacy, $org]) {
                $this->line(sprintf('#%d %s', $id, $user->name));
                $this->line('  before: '.$this->idList($legacy, $names));
                $this->line('  after:  '.$this->idList($org, $names));
            }
        }

        $this->components->warn('Resolve these before setting ORG_SCOPE_RESOLVER=org.');
    }

    /**
     * @param  list<int>|null  $legacy
     * @param  list<int>|null  $org
     * @return list<int>
     */
    private function lost(?array $legacy, ?array $org): array
    {
        if ($legacy === null) {
            return [];
        }

        if ($org === null) {
            return [];
        }

        return array_values(array_diff($legacy, $org));
    }

    /**
     * @param  list<int>|null  $legacy
     * @param  list<int>|null  $org
     * @return list<int>
     */
    private function gained(?array $legacy, ?array $org): array
    {
        if ($org === null || $legacy === null) {
            return [];
        }

        return array_values(array_diff($org, $legacy));
    }

    /**
     * @param  list<int>  $ids
     * @param  Collection<int, string>  $names
     */
    private function describe(array $ids, Collection $names): string
    {
        if ($ids === []) {
            return '';
        }

        $labels = array_map(fn (int $id) => $names[$id] ?? '#'.$id, array_slice($ids, 0, 3));

        return implode(', ', $labels).(count($ids) > 3 ? ' +'.(count($ids) - 3) : '');
    }

    /**
     * @param  list<int>|null  $ids
     * @param  Collection<int, string>  $names
     */
    private function idList(?array $ids, Collection $names): string
    {
        if ($ids === null) {
            return '(no filter)';
        }

        return implode(', ', array_map(fn (int $id) => $names[$id] ?? '#'.$id, $ids));
    }
}
