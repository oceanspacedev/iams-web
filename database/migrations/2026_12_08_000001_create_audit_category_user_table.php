<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('audit_category_user')) {
            Schema::create('audit_category_user', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('audit_category_id')->constrained('audit_categories')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['user_id', 'audit_category_id']);
            });
        }

        if (Schema::hasColumn('users', 'audit_category_id')) {
            $existing = DB::table('users')
                ->whereNotNull('audit_category_id')
                ->get(['id', 'audit_category_id']);

            $now = now();
            foreach ($existing as $row) {
                DB::table('audit_category_user')->updateOrInsert(
                    ['user_id' => $row->id, 'audit_category_id' => $row->audit_category_id],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_category_user');
    }
};
