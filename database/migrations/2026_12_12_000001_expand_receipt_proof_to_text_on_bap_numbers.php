<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bap_numbers') && Schema::hasColumn('bap_numbers', 'receipt_proof')) {
            Schema::table('bap_numbers', function (Blueprint $table) {
                $table->text('receipt_proof')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bap_numbers') && Schema::hasColumn('bap_numbers', 'receipt_proof')) {
            Schema::table('bap_numbers', function (Blueprint $table) {
                $table->string('receipt_proof', 120)->nullable()->change();
            });
        }
    }
};
