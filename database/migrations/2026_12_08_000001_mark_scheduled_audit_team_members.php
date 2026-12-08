<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('audit_auditor', 'is_scheduled')) {
            Schema::table('audit_auditor', function (Blueprint $table) {
                $table->boolean('is_scheduled')->nullable();
            });
        }

        // Legacy schedules can store the lead separately from the team.
        DB::table('audits')->select('id', 'auditor_id')->whereNotNull('auditor_id')
            ->chunkById(500, function ($audits) {
                DB::table('audit_auditor')->insertOrIgnore($audits->map(fn ($audit) => [
                    'audit_id' => $audit->id, 'user_id' => $audit->auditor_id,
                ])->all());
            });

        // Older releases used the same pivot for scheduled members and uploaders.
        // Recover assignments only from notifications for an explicitly assigned team.
        DB::table('notifications')
            ->where('type', 'App\\Notifications\\AuditScheduledNotification')
            ->where('notifiable_type', 'App\\Models\\User')
            ->where('data->message', 'not like', '%Belum ada auditor%')
            ->where(function ($query) {
                $query->where('data->url', 'like', '%/coordinator/audits/%')
                    ->orWhere('data->url', 'like', '%/auditor/audits/%');
            })
            ->select('id', 'data', 'notifiable_id')
            ->chunkById(500, function ($notifications) {
                foreach ($notifications as $notification) {
                    $auditId = json_decode($notification->data, true)['audit_id'] ?? null;
                    // Store contacts also received schedule notifications.
                    $storeContact = DB::table('audits')->join('store_user', 'store_user.store_id', '=', 'audits.store_id')
                        ->where('audits.id', $auditId)->where('store_user.user_id', $notification->notifiable_id);
                    DB::table('audit_auditor')->where('audit_id', $auditId)
                        ->whereNull('is_scheduled')->where('user_id', $notification->notifiable_id)
                        ->whereNotExists($storeContact->selectRaw('1'))
                        ->update(['is_scheduled' => true]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('audit_auditor', fn (Blueprint $table) => $table->dropColumn('is_scheduled'));
    }
};
