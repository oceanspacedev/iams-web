<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 160)->unique();
            $table->string('description', 255)->nullable();
            $table->string('store_type_code', 60)->nullable()->index();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('checklist_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_template_id')->constrained('checklist_templates')->cascadeOnDelete();
            $table->string('title', 200);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['checklist_template_id', 'sort_order']);
        });

        Schema::create('checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_section_id')->constrained('checklist_sections')->cascadeOnDelete();
            $table->string('label', 500);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['checklist_section_id', 'sort_order']);
        });

        Schema::create('audit_checklists', function (Blueprint $table) {
            $table->id();
            $table->string('checklist_number', 60)->unique();
            $table->foreignId('checklist_template_id')->nullable()->constrained('checklist_templates')->nullOnDelete();
            $table->string('template_name', 150);
            $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->string('store_name', 200);
            $table->string('store_code', 60)->nullable();
            $table->string('business_entity', 200)->nullable();
            $table->foreignId('audit_id')->nullable()->constrained('audits')->nullOnDelete();
            $table->date('check_date');
            $table->string('auditor_name', 150);
            $table->string('auditee_pic', 150)->nullable();
            $table->text('general_notes')->nullable();
            $table->string('status', 30)->default('COMPLETED'); // DRAFT | COMPLETED
            $table->json('responses');
            $table->unsignedInteger('total_items')->default(0);
            $table->unsignedInteger('answered_items')->default(0);
            $table->unsignedInteger('verified_count')->default(0);
            $table->unsignedInteger('not_verified_count')->default(0);
            $table->unsignedInteger('na_count')->default(0);
            $table->decimal('compliance_score', 5, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('check_date');
            $table->index('status');
            $table->index(['store_id', 'check_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_checklists');
        Schema::dropIfExists('checklist_items');
        Schema::dropIfExists('checklist_sections');
        Schema::dropIfExists('checklist_templates');
    }
};
