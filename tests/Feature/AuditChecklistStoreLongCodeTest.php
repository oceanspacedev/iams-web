<?php

namespace Tests\Feature;

use App\Models\AuditChecklist;
use App\Models\ChecklistTemplate;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditChecklistStoreLongCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function migrateFreshUsing(): array
    {
        if (config('database.default') !== 'sqlite') {
            return [];
        }

        $paths = array_filter(glob(database_path('migrations/*.php')), fn ($path) =>
            !str_contains(file_get_contents($path), 'MODIFY COLUMN'));

        return ['--path' => array_values($paths), '--realpath' => true];
    }

    public function test_staff_can_save_checklist_for_warehouse_with_long_store_code(): void
    {
        $staff = User::factory()->create(['is_active' => true]);
        $staff->assignRole(Role::findOrCreate('auditor', 'web'));

        $template = ChecklistTemplate::create([
            'name'            => 'Audit Distribusi (Gudang)',
            'slug'            => 'audit-distribusi-gudang-test',
            'store_type_code' => 'gudang',
            'is_active'       => true,
        ]);

        $longCode = '#TRCRB, GTC, GTHOP, GTOC, GTTSK, GMCRB, GMOLCRB, GNRCR, GOLCR, ON-GCRB, ONGNRCR';
        $longEntities = 'CV. TOP SELULAR, PT. MEDIA SELULAR INDONESIA, MAJU TECNOLOGI, ONLINE, CV. COMPLETE SELULAR, PT. SATU MEDIA INDONESIA, PT. RETAIL INDONESIA SELALU MAJU';

        $store = Store::create([
            'code'            => $longCode,
            'name'            => 'DEPO CIREBON',
            'type'            => 'gudang',
            'business_entity' => $longEntities,
            'status'          => 'active',
        ]);

        $response = $this->actingAs($staff)->post(route('audit-checklists.store'), [
            'checklist_template_id' => $template->id,
            'template_name'         => $template->name,
            'target_type'           => AuditChecklist::TARGET_STORE,
            'store_id'              => $store->id,
            'business_entity'       => $longEntities,
            'check_date'            => '2026-12-14',
            'audit_mode'            => 'OFFLINE',
            'auditor_name'          => $staff->name,
            'status'                => AuditChecklist::STATUS_COMPLETED,
            'responses'             => [
                [
                    'title' => 'Penerimaan Barang',
                    'items' => [
                        [
                            'label'     => 'Memeriksa kondisi fisik packing barang',
                            'answer'    => AuditChecklist::ANSWER_VERIFIED,
                            'note'      => '',
                            'is_manual' => false,
                        ],
                    ],
                ],
            ],
        ]);

        $checklist = AuditChecklist::latest('id')->firstOrFail();
        $response->assertRedirect(route('audit-checklists.show', $checklist->id));
        $this->assertSame($longCode, $checklist->store_code);
        $this->assertSame($longEntities, $checklist->business_entity);
    }
}
