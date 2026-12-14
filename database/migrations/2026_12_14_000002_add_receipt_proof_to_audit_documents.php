<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('audit_documents') && !Schema::hasColumn('audit_documents', 'receipt_proof')) {
            Schema::table('audit_documents', function (Blueprint $table) {
                $table->text('receipt_proof')->nullable()->after('notes');
            });

            if (Schema::hasTable('bap_numbers') && Schema::hasColumn('bap_numbers', 'receipt_proof')) {
                $rows = DB::table('bap_numbers')
                    ->whereNotNull('audit_document_id')
                    ->whereNotNull('receipt_proof')
                    ->where('receipt_proof', '!=', '')
                    ->select(['audit_document_id', 'receipt_proof'])
                    ->get();

                foreach ($rows as $row) {
                    DB::table('audit_documents')
                        ->where('id', $row->audit_document_id)
                        ->whereNull('receipt_proof')
                        ->update(['receipt_proof' => $row->receipt_proof]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('audit_documents') && Schema::hasColumn('audit_documents', 'receipt_proof')) {
            Schema::table('audit_documents', function (Blueprint $table) {
                $table->dropColumn('receipt_proof');
            });
        }
    }
};
