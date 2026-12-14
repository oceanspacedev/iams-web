<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notification_rules')) {
            Schema::table('notification_rules', function (Blueprint $table) {
                if (!Schema::hasColumn('notification_rules', 'rule_scope')) {
                    $table->string('rule_scope', 30)->default('AUDIT_SCHEDULE')->after('name')->index();
                }
                if (!Schema::hasColumn('notification_rules', 'severity')) {
                    $table->string('severity', 30)->nullable()->after('rule_scope');
                }
            });

            DB::table('notification_rules')
                ->whereNull('rule_scope')
                ->orWhere('rule_scope', '')
                ->update(['rule_scope' => 'AUDIT_SCHEDULE']);

            $hasActionPlanRules = DB::table('notification_rules')
                ->where('rule_scope', 'ACTION_PLAN')
                ->exists();

            if (!$hasActionPlanRules) {
                $now = now();
                DB::table('notification_rules')->insert([
                    [
                        'name'           => 'Action Plan Minor (H-1)',
                        'rule_scope'     => 'ACTION_PLAN',
                        'severity'       => 'MINOR',
                        'days_before'    => 1,
                        'send_time'      => '08:00',
                        'channel'        => 'whatsapp',
                        'recipient_type' => 'all',
                        'is_active'      => true,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ],
                    [
                        'name'           => 'Action Plan Medium (H-3)',
                        'rule_scope'     => 'ACTION_PLAN',
                        'severity'       => 'MEDIUM',
                        'days_before'    => 3,
                        'send_time'      => '08:00',
                        'channel'        => 'whatsapp',
                        'recipient_type' => 'all',
                        'is_active'      => true,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ],
                    [
                        'name'           => 'Action Plan Major (H-5)',
                        'rule_scope'     => 'ACTION_PLAN',
                        'severity'       => 'MAJOR',
                        'days_before'    => 5,
                        'send_time'      => '08:00',
                        'channel'        => 'whatsapp',
                        'recipient_type' => 'all',
                        'is_active'      => true,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ],
                    [
                        'name'           => 'Action Plan Hari H Deadline',
                        'rule_scope'     => 'ACTION_PLAN',
                        'severity'       => 'ALL',
                        'days_before'    => 0,
                        'send_time'      => '08:00',
                        'channel'        => 'whatsapp',
                        'recipient_type' => 'all',
                        'is_active'      => true,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ],
                    [
                        'name'           => 'Action Plan Overdue',
                        'rule_scope'     => 'ACTION_PLAN',
                        'severity'       => 'OVERDUE',
                        'days_before'    => 0,
                        'send_time'      => '08:00',
                        'channel'        => 'whatsapp',
                        'recipient_type' => 'all',
                        'is_active'      => true,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ],
                    [
                        'name'           => 'Action Plan Belum Diisi',
                        'rule_scope'     => 'ACTION_PLAN',
                        'severity'       => 'UNFILLED',
                        'days_before'    => 0,
                        'send_time'      => '08:00',
                        'channel'        => 'whatsapp',
                        'recipient_type' => 'all',
                        'is_active'      => true,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ],
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('notification_rules')) {
            if (Schema::hasColumn('notification_rules', 'rule_scope')) {
                DB::table('notification_rules')->where('rule_scope', 'ACTION_PLAN')->delete();
            }

            Schema::table('notification_rules', function (Blueprint $table) {
                if (Schema::hasColumn('notification_rules', 'severity')) {
                    $table->dropColumn('severity');
                }
                if (Schema::hasColumn('notification_rules', 'rule_scope')) {
                    $table->dropColumn('rule_scope');
                }
            });
        }
    }
};
