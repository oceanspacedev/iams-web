<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('audit_checklists')) {
            Schema::table('audit_checklists', function (Blueprint $table) {
                if (Schema::hasColumn('audit_checklists', 'store_code')) {
                    $table->string('store_code', 255)->nullable()->change();
                }
                if (Schema::hasColumn('audit_checklists', 'business_entity')) {
                    $table->text('business_entity')->nullable()->change();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('audit_checklists')) {
            Schema::table('audit_checklists', function (Blueprint $table) {
                if (Schema::hasColumn('audit_checklists', 'store_code')) {
                    $table->string('store_code', 60)->nullable()->change();
                }
                if (Schema::hasColumn('audit_checklists', 'business_entity')) {
                    $table->string('business_entity', 200)->nullable()->change();
                }
            });
        }
    }
};
