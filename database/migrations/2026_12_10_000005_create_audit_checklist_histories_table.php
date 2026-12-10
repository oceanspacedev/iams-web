<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_checklist_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_checklist_id')
                ->constrained('audit_checklists')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('user_name', 150);
            $table->string('action', 40); // CREATED | UPDATED
            $table->string('summary', 255);
            $table->json('changes')->nullable();
            $table->timestamps();

            $table->index(['audit_checklist_id', 'created_at'], 'ach_checklist_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_checklist_histories');
    }
};
