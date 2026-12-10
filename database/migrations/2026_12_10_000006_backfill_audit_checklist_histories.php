<?php

use App\Models\AuditChecklist;
use App\Models\AuditChecklistHistory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('audit_checklists') || !Schema::hasTable('audit_checklist_histories')) {
            return;
        }

        AuditChecklist::with(['creator:id,name'])
            ->whereDoesntHave('histories')
            ->chunkById(100, function ($checklists) {
                foreach ($checklists as $checklist) {
                    AuditChecklistHistory::create([
                        'audit_checklist_id' => $checklist->id,
                        'user_id'            => $checklist->created_by,
                        'user_name'          => $checklist->creator?->name ?: $checklist->auditor_name,
                        'action'             => AuditChecklistHistory::ACTION_CREATED,
                        'summary'            => "Membuat ceklis ({$checklist->statusLabel()}, {$checklist->answered_items}/{$checklist->total_items} terisi)",
                        'changes'            => null,
                        'created_at'         => $checklist->created_at ?? now(),
                        'updated_at'         => $checklist->updated_at ?? now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Preserve audit trail history entries on rollback.
    }
};
