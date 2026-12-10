<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('baps', function (Blueprint $table) {
            $table->string('custom_entity_name', 200)->nullable()->after('business_entity_id');
            $table->string('custom_entity_code', 20)->nullable()->after('custom_entity_name');
            $table->string('custom_entity_address', 255)->nullable()->after('custom_entity_code');
            $table->string('custom_entity_phone', 100)->nullable()->after('custom_entity_address');
        });
    }

    public function down(): void
    {
        Schema::table('baps', function (Blueprint $table) {
            $table->dropColumn([
                'custom_entity_name',
                'custom_entity_code',
                'custom_entity_address',
                'custom_entity_phone',
            ]);
        });
    }
};
