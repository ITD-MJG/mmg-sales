<?php

namespace App\Console\Commands;

use App\Models\Target;
use App\Models\User;
use App\Services\TargetScopeService;
use Illuminate\Console\Command;

class PruneManagerTargetRows extends Command
{
    protected $signature = 'targets:prune-managers {--force : Delete the rows instead of listing them}';

    protected $description = 'Remove target rows held by users whose number is the sum of their team';

    public function handle(): int
    {
        $rows = Target::query()
            ->selectRaw('user_id, count(*) as total_rows, sum(monthly_target) as total_target')
            ->groupBy('user_id')
            ->get()
            ->filter(fn ($row): bool => ($user = User::find($row->user_id)) && TargetScopeService::isManager($user));

        if ($rows->isEmpty()) {
            $this->info('No manager-held target rows found.');

            return self::SUCCESS;
        }

        $this->table(
            ['User', 'Rows', 'Total target'],
            $rows->map(fn ($row): array => [
                User::find($row->user_id)?->name ?? "#{$row->user_id}",
                $row->total_rows,
                number_format((float) $row->total_target, 0, ',', '.'),
            ])->all(),
        );

        if (! $this->option('force')) {
            $this->warn('Dry run. Re-run with --force to delete these rows.');

            return self::SUCCESS;
        }

        $deleted = Target::query()->whereIn('user_id', $rows->pluck('user_id'))->delete();

        $this->info("Deleted {$deleted} target rows held by managers.");

        return self::SUCCESS;
    }
}
