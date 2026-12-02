<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_category_id')->constrained('audit_categories')->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['audit_category_id', 'name']);
        });

        Schema::create('finding_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_category_id')->constrained('audit_categories')->cascadeOnDelete();
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['audit_category_id', 'name']);
        });

        $now = now();
        $categories = DB::table('audit_categories')->whereNull('deleted_at')->get();

        foreach ($categories as $cat) {
            $types = json_decode($cat->audit_types ?? '[]', true);
            if (! is_array($types)) {
                $types = [];
            }

            foreach (array_values($types) as $idx => $typeName) {
                $clean = trim((string) $typeName);
                if ($clean === '') {
                    continue;
                }
                DB::table('audit_types')->updateOrInsert(
                    [
                        'audit_category_id' => $cat->id,
                        'name'              => $clean,
                    ],
                    [
                        'is_active'  => true,
                        'sort_order' => $idx + 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }

            $topics = json_decode($cat->finding_topics ?? '[]', true);
            if (! is_array($topics)) {
                $topics = [];
            }

            foreach (array_values($topics) as $idx => $topicName) {
                $clean = trim((string) $topicName);
                if ($clean === '') {
                    continue;
                }
                DB::table('finding_topics')->updateOrInsert(
                    [
                        'audit_category_id' => $cat->id,
                        'name'              => $clean,
                    ],
                    [
                        'is_active'  => true,
                        'sort_order' => $idx + 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finding_topics');
        Schema::dropIfExists('audit_types');
    }
};
