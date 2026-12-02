<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bap_numbers', function (Blueprint $table) {
            $table->id();
            $table->date('bap_date');
            $table->json('business_entities');
            $table->string('primary_business_entity', 150)->index();
            $table->unsignedInteger('bap_number');
            $table->string('formatted_bap_number', 150);
            $table->string('pic', 150);
            $table->string('store_code', 60)->nullable();
            $table->string('purpose', 255);
            $table->json('so_result_types')->nullable();
            $table->decimal('nominal', 15, 2)->default(0);
            $table->string('status', 30)->default('PENDING');
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['primary_business_entity', 'bap_number']);
            $table->index('bap_date');
            $table->index('status');
        });

        // Ensure AUDIT FINANCE exists and default letter codes are populated where empty
        $now = now();
        $exists = DB::table('business_entities')->where('name', 'AUDIT FINANCE')->exists();
        if (!$exists) {
            $maxOrder = (int) DB::table('business_entities')->max('sort_order');
            DB::table('business_entities')->insert([
                'name'        => 'AUDIT FINANCE',
                'legal_name'  => 'AUDIT FINANCE',
                'letter_code' => 'AF',
                'is_active'   => true,
                'sort_order'  => $maxOrder + 1,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }

        $defaultCodes = [
            'PT COMPLETE SOLUSI NUSANTARA'     => 'CSN',
            'TOKO MAS / AFILIASI'              => 'TM',
            'PT. SATU MEDIA INDONESIA'         => 'SMI',
            'CV. TOP SELULAR'                  => 'TOP',
            'PT. MEDIA SELULAR INDONESIA'      => 'MSI',
            'MAJU TECNOLOGI'                   => 'MT',
            'PT. RETAIL INDONESIA SELALU MAJU' => 'RISM',
            'CV. COMPLETE SELULAR'             => 'CS',
            'AUTOEV'                           => 'AEV',
            'ONLINE'                           => 'ONL',
            'LAINNYA'                          => 'LN',
            'AUDIT FINANCE'                    => 'AF',
        ];

        foreach ($defaultCodes as $name => $code) {
            DB::table('business_entities')
                ->where('name', $name)
                ->where(function ($q) {
                    $q->whereNull('letter_code')->orWhere('letter_code', '');
                })
                ->update(['letter_code' => $code, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bap_numbers');
    }
};
