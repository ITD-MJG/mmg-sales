<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('activities', 'messaging_proof')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->dropColumn('messaging_proof');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('activities', 'messaging_proof')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->string('messaging_proof')->nullable()->after('messaging_platform');
            });
        }
    }
};
