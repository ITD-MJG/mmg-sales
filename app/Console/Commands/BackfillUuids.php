<?php

namespace App\Console\Commands;

use App\Support\UuidTables;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class BackfillUuids extends Command
{
    protected $signature = 'uuid:backfill {--table=} {--dry-run}';

    protected $description = 'Fill missing uuid values on application tables';

    public function handle(): int
    {
        $tables = $this->option('table')
            ? [$this->option('table')]
            : array_merge(UuidTables::TIER_A, UuidTables::TIER_B);

        $dryRun = (bool) $this->option('dry-run');

        foreach ($tables as $table) {
            if (! Schema::hasColumn($table, 'uuid')) {
                $this->warn("{$table}: no uuid column, skipped");

                continue;
            }

            $missing = DB::table($table)->whereNull('uuid')->count();

            if ($dryRun) {
                $this->line("{$table}: {$missing} would be filled");

                continue;
            }

            $filled = 0;

            DB::table($table)->whereNull('uuid')->orderBy('id')
                ->chunkById(500, function ($rows) use ($table, &$filled) {
                    foreach ($rows as $row) {
                        DB::table($table)->where('id', $row->id)
                            ->update(['uuid' => (string) Str::uuid7()]);

                        $filled++;
                    }
                });

            $this->line("{$table}: {$filled} filled");
        }

        return self::SUCCESS;
    }
}
