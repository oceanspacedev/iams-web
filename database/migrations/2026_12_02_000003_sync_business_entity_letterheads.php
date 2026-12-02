<?php

use Database\Seeders\BusinessEntitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('business_entities') || !Schema::hasColumn('business_entities', 'logo_path')) {
            return;
        }

        (new BusinessEntitySeeder())->run();
    }

    public function down(): void
    {
        // Non-destructive data sync migration: keep existing business entities intact on rollback.
    }
};
