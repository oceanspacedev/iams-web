<?php

use App\Models\AuditChecklist;
use App\Models\ChecklistTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REMOVED_SLUGS = [
        'audit-kospin-kspps',
        'audit-kospin-kospin',
        'audit-lifestyle-fnb',
        'audit-lifestyle-padel',
        'audit-lifestyle-playground',
        'audit-lifestyle-billiard',
        'audit-lifestyle-back-office',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('checklist_templates')) {
            return;
        }

        $templateIds = ChecklistTemplate::whereIn('slug', self::REMOVED_SLUGS)->pluck('id');
        if ($templateIds->isEmpty()) {
            return;
        }

        if (Schema::hasTable('audit_checklists')) {
            AuditChecklist::withTrashed()
                ->whereIn('checklist_template_id', $templateIds)
                ->forceDelete();
        }

        ChecklistTemplate::whereIn('id', $templateIds)->delete();
    }

    public function down(): void
    {
        // Intentional non-destructive rollback placeholder; re-seed manually if Kospin/Life Style are restored.
    }
};
