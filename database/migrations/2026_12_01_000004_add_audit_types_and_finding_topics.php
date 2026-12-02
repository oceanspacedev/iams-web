<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_categories', function (Blueprint $table) {
            if (! Schema::hasColumn('audit_categories', 'audit_types')) {
                $table->json('audit_types')->nullable()->after('description');
            }
            if (! Schema::hasColumn('audit_categories', 'finding_topics')) {
                $table->json('finding_topics')->nullable()->after('audit_types');
            }
        });

        Schema::table('audits', function (Blueprint $table) {
            if (! Schema::hasColumn('audits', 'audit_type')) {
                $table->string('audit_type', 100)->nullable()->after('category_id');
            }
        });

        Schema::table('findings', function (Blueprint $table) {
            if (! Schema::hasColumn('findings', 'finding_topic')) {
                $table->string('finding_topic', 150)->nullable()->after('category_id');
            }
        });

        $now = now();

        $retailTypes = ['Operational'];
        $retailTopics = [
            'Stock Opname',
            'Transfer Order',
            'Buku Customer, Buku COD & Buku Keluar Masuk Barang',
            'IC BIC TOKO',
            'Asset',
            'Visibility',
        ];

        $retail = DB::table('audit_categories')
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(TRIM(name)) = ?', ['audit operational retail'])
            ->first();

        if ($retail) {
            $updates = ['updated_at' => $now];
            if (empty($retail->audit_types)) {
                $updates['audit_types'] = json_encode($retailTypes, JSON_UNESCAPED_UNICODE);
            }
            if (empty($retail->finding_topics)) {
                $updates['finding_topics'] = json_encode($retailTopics, JSON_UNESCAPED_UNICODE);
            }
            DB::table('audit_categories')->where('id', $retail->id)->update($updates);
        } else {
            DB::table('audit_categories')->insert([
                'name'           => 'Audit Operational Retail',
                'description'    => 'Pemeriksaan operasional toko retail, kasir, display produk, dan kepatuhan SOP cabang ritel',
                'audit_types'    => json_encode($retailTypes, JSON_UNESCAPED_UNICODE),
                'finding_topics' => json_encode($retailTopics, JSON_UNESCAPED_UNICODE),
                'is_active'      => true,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        }

        $virtualTypes = ['Virtual : Full', 'Virtual : Qty'];
        $virtualTopics = [
            'KLERIKAL',
            'STOCK OPNAME',
            'Visibility',
            'KEHADIRAN PETUGAS TOKO',
        ];

        $virtual = DB::table('audit_categories')
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(TRIM(name)) = ?', ['audit virtual'])
            ->first();

        if ($virtual) {
            $updates = ['updated_at' => $now];
            if (empty($virtual->audit_types)) {
                $updates['audit_types'] = json_encode($virtualTypes, JSON_UNESCAPED_UNICODE);
            }
            if (empty($virtual->finding_topics)) {
                $updates['finding_topics'] = json_encode($virtualTopics, JSON_UNESCAPED_UNICODE);
            }
            DB::table('audit_categories')->where('id', $virtual->id)->update($updates);
        } else {
            DB::table('audit_categories')->insert([
                'name'           => 'Audit Virtual',
                'description'    => 'Pemeriksaan audit virtual toko ritel (Full & Qty)',
                'audit_types'    => json_encode($virtualTypes, JSON_UNESCAPED_UNICODE),
                'finding_topics' => json_encode($virtualTopics, JSON_UNESCAPED_UNICODE),
                'is_active'      => true,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            if (Schema::hasColumn('findings', 'finding_topic')) {
                $table->dropColumn('finding_topic');
            }
        });

        Schema::table('audits', function (Blueprint $table) {
            if (Schema::hasColumn('audits', 'audit_type')) {
                $table->dropColumn('audit_type');
            }
        });

        Schema::table('audit_categories', function (Blueprint $table) {
            if (Schema::hasColumn('audit_categories', 'finding_topics')) {
                $table->dropColumn('finding_topics');
            }
            if (Schema::hasColumn('audit_categories', 'audit_types')) {
                $table->dropColumn('audit_types');
            }
        });
    }
};

