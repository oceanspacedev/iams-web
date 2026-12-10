<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_checklists', function (Blueprint $table) {
            $table->string('target_type', 20)->default('store')->after('template_name');
            $table->foreignId('business_entity_id')
                ->nullable()
                ->after('business_entity')
                ->constrained('business_entities')
                ->nullOnDelete();
            $table->string('audit_mode', 50)->nullable()->after('check_date');

            $table->index(['target_type', 'check_date']);
            $table->index(['checklist_template_id', 'check_date']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_checklists', function (Blueprint $table) {
            $table->dropIndex(['target_type', 'check_date']);
            $table->dropIndex(['checklist_template_id', 'check_date']);
            $table->dropConstrainedForeignId('business_entity_id');
            $table->dropColumn(['target_type', 'audit_mode']);
        });
    }
};
