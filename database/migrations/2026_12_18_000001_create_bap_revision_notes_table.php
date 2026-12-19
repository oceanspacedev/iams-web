<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bap_revision_notes')) {
            Schema::create('bap_revision_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bap_number_id')->constrained('bap_numbers')->cascadeOnDelete();
                $table->foreignId('coordinator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('note');
                $table->string('attachment_path')->nullable();
                $table->string('attachment_name')->nullable();
                $table->boolean('wa_sent')->default(false);
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();

                $table->index(['bap_number_id', 'resolved_at']);
                $table->index(['coordinator_id', 'resolved_at']);
            });

            return;
        }

        Schema::table('bap_revision_notes', function (Blueprint $table) {
            if (Schema::hasColumn('bap_revision_notes', 'coordinator_id')) {
                $table->unsignedBigInteger('coordinator_id')->nullable()->change();
            }
            if (!Schema::hasColumn('bap_revision_notes', 'attachment_path')) {
                $table->string('attachment_path')->nullable()->after('note');
            }
            if (!Schema::hasColumn('bap_revision_notes', 'attachment_name')) {
                $table->string('attachment_name')->nullable()->after('attachment_path');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bap_revision_notes');
    }
};
