<?php

use Database\Seeders\ChecklistTemplateSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            !Schema::hasTable('checklist_templates')
            || !Schema::hasTable('checklist_sections')
            || !Schema::hasTable('checklist_items')
        ) {
            return;
        }

        (new ChecklistTemplateSeeder())->run();
    }

    public function down(): void
    {
        // Non-destructive data sync migration: preserve checklist templates on rollback.
    }
};
