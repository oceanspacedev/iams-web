<?php

use App\Models\Bap;
use App\Models\BapNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bap_numbers', function (Blueprint $table) {
            if (!Schema::hasColumn('bap_numbers', 'bap_id')) {
                $table->foreignId('bap_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('baps')
                    ->nullOnDelete();
                $table->index('bap_id');
            }
            if (!Schema::hasColumn('bap_numbers', 'bank_burden_entity')) {
                $table->string('bank_burden_entity', 150)->nullable()->after('primary_business_entity');
            }
            if (!Schema::hasColumn('bap_numbers', 'salary_burden_entity')) {
                $table->string('salary_burden_entity', 150)->nullable()->after('bank_burden_entity');
                $table->index('salary_burden_entity');
            }
            if (!Schema::hasColumn('bap_numbers', 'location_name')) {
                $table->string('location_name', 200)->nullable()->after('store_code');
            }
            if (!Schema::hasColumn('bap_numbers', 'refnote')) {
                $table->string('refnote', 200)->nullable()->after('purpose');
            }
            if (!Schema::hasColumn('bap_numbers', 'receipt_proof')) {
                $table->string('receipt_proof', 120)->nullable()->after('refnote');
            }
            if (!Schema::hasColumn('bap_numbers', 'write_off_note')) {
                $table->string('write_off_note', 150)->nullable()->after('receipt_proof');
            }
            if (!Schema::hasColumn('bap_numbers', 'nbl_amount')) {
                $table->decimal('nbl_amount', 15, 2)->default(0)->after('nominal');
            }
            if (!Schema::hasColumn('bap_numbers', 'nbh_additional_amount')) {
                $table->decimal('nbh_additional_amount', 15, 2)->default(0)->after('nbl_amount');
            }
            if (!Schema::hasColumn('bap_numbers', 'is_checked')) {
                $table->boolean('is_checked')->default(false)->after('status');
            }
            if (!Schema::hasColumn('bap_numbers', 'checked_at')) {
                $table->timestamp('checked_at')->nullable()->after('is_checked');
            }
            if (!Schema::hasColumn('bap_numbers', 'checked_by')) {
                $table->foreignId('checked_by')->nullable()->after('checked_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('bap_numbers', 'instruction')) {
                $table->string('instruction', 255)->nullable()->after('attachment_name');
            }
            if (!Schema::hasColumn('bap_numbers', 'hrd_pic')) {
                $table->string('hrd_pic', 100)->nullable()->after('instruction');
            }
            if (!Schema::hasColumn('bap_numbers', 'period_label')) {
                $table->string('period_label', 50)->nullable()->after('hrd_pic');
                $table->index('period_label');
            }
        });

        if (!Schema::hasTable('bap_number_nbh_items')) {
            Schema::create('bap_number_nbh_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bap_number_id')->constrained('bap_numbers')->cascadeOnDelete();
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('nik', 50)->nullable();
                $table->string('employee_name', 150);
                $table->string('position', 100)->nullable();
                $table->decimal('percentage', 5, 2)->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->string('salary_burden_entity', 150)->nullable();
                $table->string('hrd_pic', 100)->nullable();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['bap_number_id', 'sort_order']);
                $table->index('salary_burden_entity');
            });
        }

        // Backfill all existing active BAP documents into Nomor BAP Audit register
        Bap::with(['businessEntity', 'store'])
            ->orderBy('bap_date')
            ->orderBy('id')
            ->each(function (Bap $bap) {
                BapNumber::syncFromBap($bap);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('bap_number_nbh_items');

        Schema::table('bap_numbers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checked_by');
            $table->dropConstrainedForeignId('bap_id');
            $table->dropColumn([
                'bank_burden_entity',
                'salary_burden_entity',
                'location_name',
                'refnote',
                'receipt_proof',
                'write_off_note',
                'nbl_amount',
                'nbh_additional_amount',
                'is_checked',
                'checked_at',
                'instruction',
                'hrd_pic',
                'period_label',
            ]);
        });
    }
};
