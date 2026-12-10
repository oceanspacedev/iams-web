<?php

namespace Tests\Feature;

use App\Models\AuditChecklist;
use App\Models\BusinessEntity;
use App\Models\ChecklistTemplate;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\ChecklistTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditChecklistFeatureTest extends TestCase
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

    private function actingAuditor(): User
    {
        Role::firstOrCreate(['name' => 'auditor', 'guard_name' => 'web']);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('auditor');

        return $user;
    }

    public function test_checklist_seeder_populates_templates_idempotently(): void
    {
        $this->seed(ChecklistTemplateSeeder::class);
        $firstCount = ChecklistTemplate::count();

        $this->seed(ChecklistTemplateSeeder::class);

        $this->assertSame(11, $firstCount);
        $this->assertSame(11, ChecklistTemplate::count());
        $this->assertTrue(ChecklistTemplate::where('slug', 'audit-finance')->exists());
        $this->assertTrue(ChecklistTemplate::where('slug', 'audit-retail-toko-hp')->exists());
        $this->assertTrue(ChecklistTemplate::where('slug', 'audit-distribusi-gudang')->exists());
        $this->assertTrue(ChecklistTemplate::where('slug', 'audit-kospin-kspps')->exists());
        $this->assertTrue(ChecklistTemplate::where('slug', 'audit-lifestyle-fnb')->exists());
    }

    public function test_auditor_can_submit_checklist_for_business_entity_and_export_matrix_excel(): void
    {
        $this->seed(ChecklistTemplateSeeder::class);
        $user = $this->actingAuditor();

        $entity = BusinessEntity::firstOrCreate(
            ['name' => 'CV. COMPLETE SELULAR'],
            [
                'legal_name'  => 'CV. COMPLETE SELULAR',
                'letter_code' => 'CS',
                'is_active'   => true,
                'sort_order'  => 1,
            ]
        );

        $template = ChecklistTemplate::with('sections.items')
            ->where('slug', 'audit-finance')
            ->firstOrFail();

        $responses = $template->sections->map(function ($sec, $sIdx) {
            return [
                'id'    => $sec->id,
                'title' => $sec->title,
                'items' => $sec->items->map(function ($item, $iIdx) use ($sIdx) {
                    $ans = AuditChecklist::ANSWER_VERIFIED;
                    $note = '';
                    if ($sIdx === 0 && $iIdx === 0) {
                        $ans = AuditChecklist::ANSWER_NOT_VERIFIED;
                        $note = 'Belum ada PKS outlet';
                    } elseif ($sIdx === 0 && $iIdx === 1) {
                        $ans = AuditChecklist::ANSWER_NA;
                    }

                    return [
                        'id'     => $item->id,
                        'label'  => $item->label,
                        'answer' => $ans,
                        'note'   => $note,
                    ];
                })->all(),
            ];
        })->all();

        $this->actingAs($user)
            ->post(route('audit-checklists.store'), [
                'checklist_template_id' => $template->id,
                'target_type'           => AuditChecklist::TARGET_BUSINESS_ENTITY,
                'store_id'              => '',
                'business_entity'       => $entity->legal_name,
                'business_entity_id'    => $entity->id,
                'audit_id'              => '',
                'check_date'            => '2026-10-15',
                'audit_mode'            => '',
                'auditor_name'          => $user->name,
                'auditee_pic'           => '',
                'general_notes'         => '',
                'status'                => AuditChecklist::STATUS_COMPLETED,
                'responses'             => $responses,
            ])
            ->assertRedirect();

        $created = AuditChecklist::firstOrFail();
        $this->assertNull($created->store_id);
        $this->assertSame(AuditChecklist::TARGET_BUSINESS_ENTITY, $created->target_type);
        $this->assertSame('CV. COMPLETE SELULAR', $created->business_entity);
        $this->assertSame('CS', $created->store_code);
        $this->assertSame(1, $created->not_verified_count);
        $this->assertSame(1, $created->na_count);
        // 47 items total: 1 NOT_VERIFIED, 1 NA, 45 VERIFIED -> 45 / (45 + 1) = 97.83%
        $this->assertEqualsWithDelta(97.83, (float) $created->compliance_score, 0.02);

        // Submit second custom manual Badan Usaha checklist in same template + month
        $this->actingAs($user)
            ->post(route('audit-checklists.store'), [
                'checklist_template_id' => $template->id,
                'target_type'           => AuditChecklist::TARGET_BUSINESS_ENTITY,
                'business_entity'       => 'PT. TEST MANUAL ENTITY',
                'check_date'            => '2026-10-20',
                'auditor_name'          => $user->name,
                'status'                => AuditChecklist::STATUS_COMPLETED,
                'responses'             => $responses,
            ])
            ->assertRedirect();

        $second = AuditChecklist::orderByDesc('id')->firstOrFail();
        $this->assertSame('PT. TEST MANUAL ENTITY', $second->store_name);
        $this->assertNull($second->business_entity_id);

        // Export Matrix Excel
        $resp = $this->actingAs($user)->get(route('audit-checklists.export-matrix-excel', [
            'template_id' => $template->id,
            'period'      => '2026-10',
        ]));

        $resp->assertOk();
        $file = $resp->getFile();
        $ss = IOFactory::load($file->getPathname());
        $this->assertSame(['REKAP HASIL', 'MATRIKS CEKLIS', 'TEMUAN (X)'], $ss->getSheetNames());

        $matrix = $ss->getSheetByName('MATRIKS CEKLIS');
        $this->assertSame('CS', $matrix->getCell('C4')->getValue());
        $this->assertSame('PT. TEST MANUAL ENTITY', $matrix->getCell('D4')->getValue());

        $recap = $ss->getSheetByName('REKAP HASIL');
        $this->assertStringContainsString('CV. COMPLETE SELULAR', (string) $recap->getCell('B5')->getValue());

        $failedSheet = $ss->getSheetByName('TEMUAN (X)');
        $this->assertStringContainsString('Belum ada PKS outlet', (string) $failedSheet->getCell('G5')->getValue());
    }

    public function test_auditor_can_submit_checklist_for_store_with_custom_business_entity(): void
    {
        $this->seed(ChecklistTemplateSeeder::class);
        $user = $this->actingAuditor();

        $store = Store::create([
            'code'            => 'THM02',
            'name'            => 'CS THM02',
            'type'            => 'toko',
            'business_entity' => 'CV. COMPLETE SELULAR',
            'is_active'       => true,
        ]);

        $template = ChecklistTemplate::with('sections.items')
            ->where('slug', 'audit-retail-toko-hp')
            ->firstOrFail();

        $responses = $template->sections->map(fn ($sec) => [
            'id'    => $sec->id,
            'title' => $sec->title,
            'items' => $sec->items->map(fn ($item) => [
                'id'     => $item->id,
                'label'  => $item->label,
                'answer' => AuditChecklist::ANSWER_VERIFIED,
                'note'   => '',
            ])->all(),
        ])->all();

        $this->actingAs($user)
            ->post(route('audit-checklists.store'), [
                'checklist_template_id' => $template->id,
                'target_type'           => AuditChecklist::TARGET_STORE,
                'store_id'              => $store->id,
                'business_entity'       => 'CV. COMPLETE SELULAR',
                'check_date'            => '2026-10-18',
                'auditor_name'          => $user->name,
                'status'                => AuditChecklist::STATUS_COMPLETED,
                'responses'             => $responses,
            ])
            ->assertRedirect();

        $chk = AuditChecklist::firstOrFail();
        $this->assertSame($store->id, $chk->store_id);
        $this->assertSame('CV. COMPLETE SELULAR', $chk->business_entity);
        $this->assertEquals(100.0, (float) $chk->compliance_score);

        // Verify Inertia index and create pages return seeded templates and businessEntities cleanly
        $this->actingAs($user)
            ->get(route('audit-checklists.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('AuditChecklists/Index')
                ->has('templates', 11)
                ->has('businessEntities')
                ->has('checklists', 1)
            );

        $this->actingAs($user)
            ->get(route('audit-checklists.create'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('AuditChecklists/Form')
                ->has('templates', 11)
                ->has('businessEntities')
            );
    }

    public function test_auditor_can_export_full_five_sheet_workbook_matching_excel_template(): void
    {
        $this->seed(ChecklistTemplateSeeder::class);
        $user = $this->actingAuditor();

        $financeTpl = ChecklistTemplate::with('sections.items')->where('slug', 'audit-finance')->firstOrFail();
        $retailTpl = ChecklistTemplate::with('sections.items')->where('slug', 'audit-retail-toko-hp')->firstOrFail();
        $fnbTpl = ChecklistTemplate::with('sections.items')->where('slug', 'audit-lifestyle-fnb')->firstOrFail();

        $buildResponses = function (ChecklistTemplate $tpl, ?int $failFirstItemId = null, string $failNote = 'Belum lengkap') {
            $failedUsed = false;
            return $tpl->sections->map(fn ($sec) => [
                'id'    => $sec->id,
                'title' => $sec->title,
                'items' => $sec->items->map(function ($item) use (&$failedUsed, $failFirstItemId, $failNote) {
                    $shouldFail = !$failedUsed && ($failFirstItemId ? $item->id === $failFirstItemId : true);
                    if ($shouldFail && $failFirstItemId !== 0) {
                        $failedUsed = true;
                        return [
                            'id'     => $item->id,
                            'label'  => $item->label,
                            'answer' => AuditChecklist::ANSWER_NOT_VERIFIED,
                            'note'   => $failNote,
                        ];
                    }
                    return [
                        'id'     => $item->id,
                        'label'  => $item->label,
                        'answer' => AuditChecklist::ANSWER_VERIFIED,
                        'note'   => '',
                    ];
                })->all(),
            ])->all();
        };

        $entityCs = BusinessEntity::where('letter_code', 'CS')->firstOrFail();
        AuditChecklist::create([
            'checklist_number'      => 'CHK/2026/010',
            'checklist_template_id' => $financeTpl->id,
            'template_name'         => $financeTpl->name,
            'target_type'           => AuditChecklist::TARGET_BUSINESS_ENTITY,
            'business_entity_id'    => $entityCs->id,
            'store_code'            => 'CS',
            'store_name'            => $entityCs->legal_name,
            'business_entity'       => $entityCs->legal_name,
            'check_date'            => '2026-10-05',
            'audit_mode'            => 'Operational / Visit',
            'auditor_name'          => $user->name,
            'status'                => AuditChecklist::STATUS_COMPLETED,
            'responses'             => $buildResponses($financeTpl, null, 'PKS belum ditandatangani'),
        ] + AuditChecklist::summarizeResponses($buildResponses($financeTpl, null, 'PKS belum ditandatangani')));

        $storeHp = Store::create([
            'code'            => 'TMEGU',
            'name'            => 'UNBOXING MEGU',
            'type'            => 'toko',
            'business_entity' => 'CV. COMPLETE SELULAR',
            'is_active'       => true,
        ]);
        AuditChecklist::create([
            'checklist_number'      => 'CHK/2026/011',
            'checklist_template_id' => $retailTpl->id,
            'template_name'         => $retailTpl->name,
            'target_type'           => AuditChecklist::TARGET_STORE,
            'store_id'              => $storeHp->id,
            'store_code'            => 'TMEGU',
            'store_name'            => 'UNBOXING MEGU',
            'business_entity'       => 'CV. COMPLETE SELULAR',
            'check_date'            => '2026-10-08',
            'audit_mode'            => 'Operational / Visit',
            'auditor_name'          => $user->name,
            'status'                => AuditChecklist::STATUS_COMPLETED,
            'responses'             => $buildResponses($retailTpl, null, 'Selisih harga SRP'),
        ] + AuditChecklist::summarizeResponses($buildResponses($retailTpl, null, 'Selisih harga SRP')));

        $storeFnb = Store::create([
            'code'            => 'ULON1',
            'name'            => 'ULON SIGNATURE',
            'type'            => 'toko',
            'business_entity' => 'PT. MONDE SELULAR GEMILANG',
            'is_active'       => true,
        ]);
        AuditChecklist::create([
            'checklist_number'      => 'CHK/2026/012',
            'checklist_template_id' => $fnbTpl->id,
            'template_name'         => $fnbTpl->name,
            'target_type'           => AuditChecklist::TARGET_STORE,
            'store_id'              => $storeFnb->id,
            'store_code'            => 'ULON1',
            'store_name'            => 'ULON SIGNATURE',
            'business_entity'       => 'PT. MONDE SELULAR GEMILANG',
            'check_date'            => '2026-10-14',
            'audit_mode'            => 'Operational / Visit',
            'auditor_name'          => $user->name,
            'status'                => AuditChecklist::STATUS_COMPLETED,
            'responses'             => $buildResponses($fnbTpl, null, 'Lampu signage redup'),
        ] + AuditChecklist::summarizeResponses($buildResponses($fnbTpl, null, 'Lampu signage redup')));

        $resp = $this->actingAs($user)->get(route('audit-checklists.export-matrix-excel', [
            'template_id' => 'all',
            'period'      => '2026-10',
        ]));

        $resp->assertOk();
        $ss = IOFactory::load($resp->getFile()->getPathname());

        $this->assertSame([
            '10. ✓ FINANCE',
            '10. ✓ RETAIL',
            '10. ✓ DISTRIBUSI',
            '10. ✓ KOSPIN',
            '10. ✓ LIFE STYLE',
        ], $ss->getSheetNames());

        foreach ($ss->getAllSheets() as $s) {
            $this->assertSame('FFC000', $s->getTabColor()->getRGB());
        }

        // Verify Finance has per-section summary formula & RINGKASAN COMPLIANCE CHECKLIST
        $finSheet = $ss->getSheetByName('10. ✓ FINANCE');
        $finText = [];
        for ($r = 1; $r <= $finSheet->getHighestRow(); $r++) {
            $finText[] = (string) $finSheet->getCell("A{$r}")->getValue();
        }
        $this->assertContains('RINGKASAN COMPLIANCE CHECKLIST', $finText);
        $this->assertTrue(collect($finText)->contains(fn ($v) => str_starts_with($v, '% Compliance ')));

        // Verify Retail has REKAP HASIL CEKLIST AUDIT + REKAP ITEM TIDAK SESUAI (X)
        $retSheet = $ss->getSheetByName('10. ✓ RETAIL');
        $retText = [];
        for ($r = 1; $r <= $retSheet->getHighestRow(); $r++) {
            $retText[] = (string) $retSheet->getCell("A{$r}")->getValue();
        }
        $this->assertContains('A. TOKO RETAIL HP', $retText);
        $this->assertContains('B. TOKO RETAIL AUTO EV', $retText);
        $this->assertContains('REKAP HASIL CEKLIST AUDIT', $retText);
        $this->assertContains('REKAP ITEM TIDAK SESUAI (X) – RETAIL HP', $retText);

        // Verify Life Style has ULON SIGNATURE + SUMMARY TEMUAN
        $lsSheet = $ss->getSheetByName('10. ✓ LIFE STYLE');
        $lsText = [];
        for ($r = 1; $r <= $lsSheet->getHighestRow(); $r++) {
            $lsText[] = (string) $lsSheet->getCell("A{$r}")->getValue();
        }
        $this->assertContains('▼ ULON SIGNATURE', $lsText);
        $this->assertTrue(collect($lsText)->contains(fn ($v) => str_contains($v, 'SUMMARY TEMUAN (ITEM ✗)')));
    }
}
