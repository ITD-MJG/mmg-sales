<?php

use App\Support\UuidTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pivots and tables with no model on the write path (attach/sync/raw SQL) get
 * their uuid from the database, so no call site has to change.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (UuidTables::TIER_B as $table) {
            DB::statement("ALTER TABLE {$table} ADD uuid CHAR(36) NULL AFTER id");
            DB::statement("UPDATE {$table} SET uuid = (UUID()) WHERE uuid IS NULL");
            DB::statement("ALTER TABLE {$table} MODIFY uuid CHAR(36) NOT NULL DEFAULT (UUID())");
            DB::statement("ALTER TABLE {$table} ADD UNIQUE KEY {$table}_uuid_unique (uuid)");
        }
    }

    public function down(): void
    {
        foreach (array_reverse(UuidTables::TIER_B) as $table) {
            DB::statement("ALTER TABLE {$table} DROP KEY {$table}_uuid_unique");
            DB::statement("ALTER TABLE {$table} DROP COLUMN uuid");
        }
    }
};
