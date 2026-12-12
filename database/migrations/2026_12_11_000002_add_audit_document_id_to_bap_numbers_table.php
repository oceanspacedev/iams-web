<?php

use App\Models\AuditDocument;
use App\Models\BapNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('bap_numbers', 'audit_document_id')) {
            Schema::table('bap_numbers', function (Blueprint $table) {
                $table->foreignId('audit_document_id')
                    ->nullable()
                    ->after('bap_id')
                    ->constrained('audit_documents')
                    ->nullOnDelete();

                $table->index('audit_document_id');
            });
        }

        Schema::table('bap_numbers', function (Blueprint $table) {
            $table->string('store_code', 255)->nullable()->change();
        });

        // Backfill existing uploaded BAP documents (from active audits)
        AuditDocument::where('document_type', 'BAP')
            ->whereHas('audit')
            ->with(['audit.store', 'audit.auditor', 'audit.findings', 'uploader'])
            ->orderBy('id')
            ->each(function (AuditDocument $doc) {
                BapNumber::syncFromAuditDocument($doc);
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('bap_numbers', 'audit_document_id')) {
            Schema::table('bap_numbers', function (Blueprint $table) {
                $table->dropConstrainedForeignId('audit_document_id');
            });
        }
    }
};
