<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_emails', function (Blueprint $table) {
            $table->string('direction', 10)->default('outbound')->after('activity_id');
            $table->string('from_address')->nullable()->after('user_id');
            $table->string('message_id')->nullable()->unique()->after('subject');
            $table->string('reply_token', 32)->nullable()->unique()->after('message_id');
            $table->foreignId('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('activity_emails', function (Blueprint $table) {
            $table->dropUnique(['message_id']);
            $table->dropUnique(['reply_token']);
            $table->dropColumn(['direction', 'from_address', 'message_id', 'reply_token']);
        });
    }
};
