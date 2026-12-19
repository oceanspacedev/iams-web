<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('audits')) {
            return;
        }

        // Bebaskan audit_number pada jadwal audit yang sudah dihapus (soft-delete)
        // agar nomor surat tugas / BAP (misal 406/INTERNAL AUDIT/CS/XII/2026) bisa dipakai lagi.
        DB::table('audits')
            ->whereNotNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'audit_number'])
            ->each(function ($row) {
                $suffix = '-DEL-' . $row->id;
                $current = (string) ($row->audit_number ?? '');
                if ($current === '' || str_ends_with($current, $suffix)) {
                    return;
                }

                $maxBase = max(1, 50 - strlen($suffix));
                $archived = mb_substr($current, 0, $maxBase) . $suffix;

                DB::table('audits')
                    ->where('id', $row->id)
                    ->update(['audit_number' => $archived]);
            });
    }

    public function down(): void
    {
        // Tidak perlu mengembalikan nomor audit yang sudah soft-delete karena bisa bentrok unique index.
    }
};
