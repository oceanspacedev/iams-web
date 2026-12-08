<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'audit_category_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('audit_category_id')
                    ->nullable()
                    ->after('requested_role')
                    ->constrained('audit_categories')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'audit_category_id')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('audit_category_id'));
        }
    }
};
