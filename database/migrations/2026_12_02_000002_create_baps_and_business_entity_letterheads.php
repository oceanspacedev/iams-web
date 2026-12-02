<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_entities', function (Blueprint $table) {
            $table->string('legal_name', 200)->nullable()->after('name');
            $table->string('letter_code', 20)->nullable()->after('legal_name');
            $table->string('address', 255)->nullable()->after('letter_code');
            $table->string('phone', 100)->nullable()->after('address');
            $table->string('logo_path')->nullable()->after('phone');
        });

        Schema::create('baps', function (Blueprint $table) {
            $table->id();
            $table->string('number', 120)->unique();
            $table->unsignedInteger('sequence');
            $table->unsignedSmallInteger('year');

            $table->foreignId('business_entity_id')->nullable()->constrained('business_entities')->nullOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->foreignId('audit_id')->nullable()->constrained('audits')->nullOnDelete();

            $table->string('subject', 200);
            $table->string('location_label', 200);
            $table->date('bap_date');
            $table->string('city', 100);

            $table->text('intro_text');
            $table->text('finding_text')->nullable();
            $table->json('item_groups')->nullable();
            $table->decimal('total_loss', 15, 2)->default(0);
            $table->json('responsibles')->nullable();

            $table->string('auditor_name', 150);
            $table->string('auditor_position', 150)->default('Team Internal Audit');
            $table->string('auditor_signature_path')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['year', 'sequence']);
            $table->index('bap_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('baps');

        Schema::table('business_entities', function (Blueprint $table) {
            $table->dropColumn(['legal_name', 'letter_code', 'address', 'phone', 'logo_path']);
        });
    }
};
