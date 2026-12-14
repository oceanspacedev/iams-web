<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('action_plans')) {
            Schema::table('action_plans', function (Blueprint $table) {
                if (!Schema::hasColumn('action_plans', 'last_reminder_sent_at')) {
                    $table->timestamp('last_reminder_sent_at')->nullable()->after('status');
                }
                if (!Schema::hasColumn('action_plans', 'last_reminder_type')) {
                    $table->string('last_reminder_type', 30)->nullable()->after('last_reminder_sent_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('action_plans')) {
            Schema::table('action_plans', function (Blueprint $table) {
                if (Schema::hasColumn('action_plans', 'last_reminder_type')) {
                    $table->dropColumn('last_reminder_type');
                }
                if (Schema::hasColumn('action_plans', 'last_reminder_sent_at')) {
                    $table->dropColumn('last_reminder_sent_at');
                }
            });
        }
    }
};
