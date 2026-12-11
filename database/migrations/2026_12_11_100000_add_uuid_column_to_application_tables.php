<?php

use App\Support\UuidTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (UuidTables::TIER_A as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->uuid('uuid')->nullable()->after('id')->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(UuidTables::TIER_A) as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropUnique(['uuid']));
        }

        foreach (array_reverse(UuidTables::TIER_A) as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('uuid'));
        }
    }
};
