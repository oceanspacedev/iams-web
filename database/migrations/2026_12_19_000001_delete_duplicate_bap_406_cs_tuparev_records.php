<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bap_numbers')) {
            return;
        }

        // Hapus khusus data duplikat/bug No. BAP 406 & 406A (CS TUPAREV, 18/12/2026, Rp 0, Pending, tanpa file)
        DB::table('bap_numbers')
            ->where('bap_number', 406)
            ->whereDate('bap_date', '2026-12-18')
            ->where(function ($q) {
                $q->where('formatted_bap_number', 'like', '406/INTERNAL%AUDIT/CS/XII/2026%')
                    ->orWhere('formatted_bap_number', 'like', '406A/INTERNAL%AUDIT/CS/XII/2026%');
            })
            ->where('primary_business_entity', 'CV. COMPLETE SELULAR')
            ->whereRaw('LOWER(TRIM(COALESCE(pic, \'\'))) = ?', ['ahmad ramdhani'])
            ->where(function ($q) {
                $q->whereRaw('UPPER(TRIM(COALESCE(location_name, \'\'))) = ?', ['CS TUPAREV'])
                    ->orWhereRaw('UPPER(TRIM(COALESCE(store_code, \'\'))) = ?', ['CS TUPAREV']);
            })
            ->where('is_checked', false)
            ->where('status', 'PENDING')
            ->where(function ($q) {
                $q->where('nominal', 0)->orWhereNull('nominal');
            })
            ->whereNull('bap_id')
            ->whereNull('audit_document_id')
            ->where(function ($q) {
                $q->whereNull('attachment_path')->orWhere('attachment_path', '');
            })
            ->delete();
    }

    public function down(): void
    {
        // One-off data cleanup; tidak perlu dikembalikan.
    }
};
