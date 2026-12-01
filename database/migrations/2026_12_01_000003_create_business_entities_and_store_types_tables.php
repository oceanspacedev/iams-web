<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('business_entities')) {
            Schema::create('business_entities', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150)->unique();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });

            $now = now();
            $entities = [
                'PT COMPLETE SOLUSI NUSANTARA',
                'TOKO MAS / AFILIASI',
                'PT. SATU MEDIA INDONESIA',
                'CV. TOP SELULAR',
                'PT. MEDIA SELULAR INDONESIA',
                'MAJU TECNOLOGI',
                'PT. RETAIL INDONESIA SELALU MAJU',
                'CV. COMPLETE SELULAR',
                'AUTOEV',
                'ONLINE',
                'LAINNYA',
            ];

            foreach ($entities as $index => $name) {
                DB::table('business_entities')->insert([
                    'name'       => $name,
                    'is_active'  => true,
                    'sort_order' => $index + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (!Schema::hasTable('store_types')) {
            Schema::create('store_types', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name', 100)->unique();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });

            $now = now();
            $types = [
                ['code' => 'toko',          'name' => 'TOKO'],
                ['code' => 'gudang',        'name' => 'GUDANG'],
                ['code' => 'head_office',   'name' => 'HEAD OFFICE'],
                ['code' => 'gudang_salles', 'name' => 'GUDANG SALLES'],
                ['code' => 'instansi',      'name' => 'INSTANSI'],
                ['code' => 'afiliasi',      'name' => 'AFILIASI'],
                ['code' => 'lainnya',       'name' => 'LAINNYA'],
            ];

            foreach ($types as $index => $type) {
                DB::table('store_types')->insert([
                    'code'       => $type['code'],
                    'name'       => $type['name'],
                    'is_active'  => true,
                    'sort_order' => $index + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_types');
        Schema::dropIfExists('business_entities');
    }
};
