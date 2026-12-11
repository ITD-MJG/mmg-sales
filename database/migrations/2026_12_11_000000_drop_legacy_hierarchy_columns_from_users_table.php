<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The org tree replaced both columns. Scope now comes from the unit a user
 * leads; the unit they sit in replaced the territory field, and the leader of
 * that unit replaced the manager pointer.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'territory_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropForeign(['territory_id']);
                $table->dropColumn('territory_id');
            });
        }

        if (Schema::hasColumn('users', 'manager_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropForeign(['manager_id']);
                $table->dropColumn('manager_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'territory_id')) {
                $table->foreignId('territory_id')->nullable()->after('position_id')->constrained()->nullOnDelete();
            }

            if (! Schema::hasColumn('users', 'manager_id')) {
                $table->foreignId('manager_id')->nullable()->after('territory_id')->constrained('users')->nullOnDelete();
            }
        });
    }
};
