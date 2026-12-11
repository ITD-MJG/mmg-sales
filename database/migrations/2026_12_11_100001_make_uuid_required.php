<?php

use App\Support\UuidTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (UuidTables::TIER_A as $table) {
            $missing = DB::table($table)->whereNull('uuid')->count();

            if ($missing > 0) {
                throw new RuntimeException(
                    "{$table} still has {$missing} rows without a uuid; run `php artisan uuid:backfill` first."
                );
            }

            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->uuid('uuid')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        foreach (UuidTables::TIER_A as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->uuid('uuid')->nullable()->change());
        }
    }
};
