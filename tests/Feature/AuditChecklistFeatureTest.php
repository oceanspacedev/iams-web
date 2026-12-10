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

        $this->assertSame(4, $firstCount);
        $this->assertSame(4, ChecklistTemplate::count());
        $this->assertTrue(ChecklistTemplate::where('slug', 'audit-finance')->exists());
        $this->assertTrue(ChecklistTemplate::where('slug', 'audit-retail-toko-hp')->exists());
        $this->assertTrue(ChecklistTemplate::where('slug', 'audit-retail-auto-ev')->exists());
        $this->assertTrue(ChecklistTemplate::where('slug', 'audit-distribusi-gudang')->exists());
        $this->assertFalse(ChecklistTemplate::where('slug', 'audit-kospin-kspps')->exists());
        $this->assertFalse(ChecklistTemplate::where('slug', 'audit-lifestyle-fnb')->exists());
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
                ->has('templates', 4)
                ->has('businessEntities')
                ->has('checklists', 1)
            );

        $this->actingAs($user)
            ->get(route('audit-checklists.create'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('AuditChecklists/Form')
                ->has('templates', 4)
                ->has('businessEntities')
            );
    }

    public function test_auditor_can_export_full_three_sheet_workbook_matching_excel_template(): void
    {
        $this->seed(ChecklistTemplateSeeder::class);
        $user = $this->actingAuditor();

        $financeTpl = ChecklistTemplate::with('sections.items')->where('slug', 'audit-finance')->firstOrFail();
        $retailTpl = ChecklistTemplate::with('sections.items')->where('slug', 'audit-retail-toko-hp')->firstOrFail();
        $distTpl = ChecklistTemplate::with('sections.items')->where('slug', 'audit-distribusi-gudang')->firstOrFail();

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

        $storeGudang = Store::create([
            'code'            => 'GDG-JKT',
            'name'            => 'JAKARTA Gudang Online',
            'type'            => 'gudang',
            'business_entity' => 'PT. DATA SELULAR TEKNOLOGI',
            'is_active'       => true,
        ]);
        AuditChecklist::create([
            'checklist_number'      => 'CHK/2026/012',
            'checklist_template_id' => $distTpl->id,
            'template_name'         => $distTpl->name,
            'target_type'           => AuditChecklist::TARGET_STORE,
            'store_id'              => $storeGudang->id,
            'store_code'            => 'GDG-JKT',
            'store_name'            => 'JAKARTA Gudang Online',
            'business_entity'       => 'PT. DATA SELULAR TEKNOLOGI',
            'check_date'            => '2026-10-14',
            'audit_mode'            => 'Operational / Visit',
            'auditor_name'          => $user->name,
            'status'                => AuditChecklist::STATUS_COMPLETED,
            'responses'             => $buildResponses($distTpl, null, 'Body checking belum ditandatangani'),
        ] + AuditChecklist::summarizeResponses($buildResponses($distTpl, null, 'Body checking belum ditandatangani')));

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

        // Verify Distribusi has A. CEKLIST PEKERJAAN GUDANG + REKAP ITEM TIDAK SESUAI (X)
        $distSheet = $ss->getSheetByName('10. ✓ DISTRIBUSI');
        $distText = [];
        for ($r = 1; $r <= $distSheet->getHighestRow(); $r++) {
            $distText[] = (string) $distSheet->getCell("A{$r}")->getValue();
        }
        $this->assertContains('A. CEKLIST PEKERJAAN GUDANG', $distText);
        $this->assertContains('REKAP HASIL CEKLIST AUDIT', $distText);
        $this->assertContains('REKAP ITEM TIDAK SESUAI (X)', $distText);
    }

    public function test_auditor_can_view_checklist_monitoring_dashboard_weekly_and_monthly(): void
    {
        $this->seed(ChecklistTemplateSeeder::class);
        $user = $this->actingAuditor();

        $financeTpl = ChecklistTemplate::with('sections.items')->where('slug', 'audit-finance')->firstOrFail();
        $retailTpl = ChecklistTemplate::with('sections.items')->where('slug', 'audit-retail-toko-hp')->firstOrFail();

        $entityCs = BusinessEntity::where('letter_code', 'CS')->firstOrFail();
        BusinessEntity::where('letter_code', 'MSI')->firstOrFail();

        $storeDone = Store::create([
            'code'            => 'THM02',
            'name'            => 'HPM SINDANG',
            'type'            => 'toko',
            'business_entity' => 'CV. COMPLETE SELULAR',
            'is_active'       => true,
        ]);
        Store::create([
            'code'            => 'GS',
            'name'            => 'CS SINDANG',
            'type'            => 'toko',
            'business_entity' => 'CV. COMPLETE SELULAR',
            'is_active'       => true,
        ]);
        Store::create([
            'code'            => 'TMSDG',
            'name'            => 'AUTO EV SINDANG',
            'type'            => 'toko',
            'business_entity' => 'PT. MAJU KENDARAAN LISTRIK INDONESIA',
            'is_active'       => true,
        ]);
        Store::create([
            'code'            => 'GDG-CRB',
            'name'            => 'CIREBON GCRB',
            'type'            => 'gudang',
            'business_entity' => 'PT. DATA SELULAR TEKNOLOGI',
            'is_active'       => true,
        ]);

        $buildOk = fn (ChecklistTemplate $tpl) => $tpl->sections->map(fn ($sec) => [
            'id'    => $sec->id,
            'title' => $sec->title,
            'items' => $sec->items->map(fn ($item) => [
                'id'     => $item->id,
                'label'  => $item->label,
                'answer' => AuditChecklist::ANSWER_VERIFIED,
                'note'   => '',
            ])->all(),
        ])->all();

        // Mark Finance CS completed on Week 1 (2026-12-03) and Retail THM02 completed on Week 2 (2026-12-10)
        AuditChecklist::create([
            'checklist_number'      => 'CHK/2026/090',
            'checklist_template_id' => $financeTpl->id,
            'template_name'         => $financeTpl->name,
            'target_type'           => AuditChecklist::TARGET_BUSINESS_ENTITY,
            'business_entity_id'    => $entityCs->id,
            'store_code'            => 'CS',
            'store_name'            => $entityCs->legal_name,
            'business_entity'       => $entityCs->legal_name,
            'check_date'            => '2026-12-03',
            'auditor_name'          => $user->name,
            'status'                => AuditChecklist::STATUS_COMPLETED,
            'responses'             => $buildOk($financeTpl),
        ] + AuditChecklist::summarizeResponses($buildOk($financeTpl)));

        AuditChecklist::create([
            'checklist_number'      => 'CHK/2026/091',
            'checklist_template_id' => $retailTpl->id,
            'template_name'         => $retailTpl->name,
            'target_type'           => AuditChecklist::TARGET_STORE,
            'store_id'              => $storeDone->id,
            'store_code'            => 'THM02',
            'store_name'            => 'HPM SINDANG',
            'business_entity'       => 'CV. COMPLETE SELULAR',
            'check_date'            => '2026-12-10',
            'auditor_name'          => $user->name,
            'status'                => AuditChecklist::STATUS_COMPLETED,
            'responses'             => $buildOk($retailTpl),
        ] + AuditChecklist::summarizeResponses($buildOk($retailTpl)));

        // Monthly view should report 2 completed and pending units for remaining stores/entities/warehouses
        $this->actingAs($user)
            ->get(route('audit-checklists.dashboard', ['mode' => 'monthly', 'period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('AuditChecklists/Dashboard')
                ->where('kpi.completed_units', 2)
                ->where('kpi.pending_units', fn ($n) => $n >= 3)
                ->has('divisionCards', 4)
                ->has('weeklySeries', 5)
            );

        // Weekly view Week 1 should show only Week 1 checklist (Finance CS -> 1 completed)
        $this->actingAs($user)
            ->get(route('audit-checklists.dashboard', ['mode' => 'weekly', 'period' => '2026-12', 'week' => '1']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('AuditChecklists/Dashboard')
                ->where('filters.mode', 'weekly')
                ->where('filters.week', '1')
                ->where('kpi.completed_units', 1)
            );

        // Create page pre-selection passes initialStoreId cleanly
        $this->actingAs($user)
            ->get(route('audit-checklists.create', ['template_id' => $retailTpl->id, 'store_id' => $storeDone->id]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('AuditChecklists/Form')
                ->where('initialTemplateId', $retailTpl->id)
                ->where('initialStoreId', (string) $storeDone->id)
            );
    }

    public function test_checklist_prevents_duplicates_across_users_and_tracks_manual_items_and_history(): void
    {
        $this->seed(ChecklistTemplateSeeder::class);
        $userOne = $this->actingAuditor();
        $userTwo = User::factory()->create(['is_active' => true, 'name' => 'Auditor Kedua']);
        $userTwo->assignRole('auditor');

        $entityCs = BusinessEntity::where('letter_code', 'CS')->firstOrFail();
        $financeTpl = ChecklistTemplate::with('sections.items')->where('slug', 'audit-finance')->firstOrFail();

        $responses = $financeTpl->sections->map(fn ($sec) => [
            'id'    => $sec->id,
            'title' => $sec->title,
            'items' => $sec->items->map(fn ($item) => [
                'id'     => $item->id,
                'label'  => $item->label,
                'answer' => AuditChecklist::ANSWER_VERIFIED,
                'note'   => '',
            ])->all(),
        ])->all();

        // User 1 submits initial checklist
        $this->actingAs($userOne)
            ->post(route('audit-checklists.store'), [
                'checklist_template_id' => $financeTpl->id,
                'target_type'           => AuditChecklist::TARGET_BUSINESS_ENTITY,
                'business_entity_id'    => $entityCs->id,
                'business_entity'       => $entityCs->legal_name,
                'check_date'            => '2026-12-05',
                'auditor_name'          => $userOne->name,
                'status'                => AuditChecklist::STATUS_COMPLETED,
                'responses'             => $responses,
            ])
            ->assertRedirect();

        $checklist = AuditChecklist::firstOrFail();
        $this->assertSame(1, $checklist->histories()->count());
        $this->assertSame('CREATED', $checklist->histories()->first()->action);

        // User 2 checks duplicate detection endpoint -> finds User 1's checklist
        $this->actingAs($userTwo)
            ->getJson(route('audit-checklists.check-duplicate', [
                'template_id'        => $financeTpl->id,
                'target_type'        => AuditChecklist::TARGET_BUSINESS_ENTITY,
                'business_entity_id' => $entityCs->id,
                'check_date'         => '2026-12-10',
            ]))
            ->assertOk()
            ->assertJsonPath('duplicate.id', $checklist->id)
            ->assertJsonPath('duplicate.checklist_number', $checklist->checklist_number);

        // Attempting a second store() for the same unit & month is rejected cleanly (no double record)
        $this->actingAs($userTwo)
            ->post(route('audit-checklists.store'), [
                'checklist_template_id' => $financeTpl->id,
                'target_type'           => AuditChecklist::TARGET_BUSINESS_ENTITY,
                'business_entity_id'    => $entityCs->id,
                'business_entity'       => $entityCs->legal_name,
                'check_date'            => '2026-12-10',
                'auditor_name'          => $userTwo->name,
                'status'                => AuditChecklist::STATUS_COMPLETED,
                'responses'             => $responses,
            ])
            ->assertSessionHasErrors('duplicate');

        $this->assertSame(1, AuditChecklist::count());

        // User 2 edits the shared checklist: flips first item to NOT_VERIFIED and appends a manual item
        $updatedResponses = $responses;
        $updatedResponses[0]['items'][0]['answer'] = AuditChecklist::ANSWER_NOT_VERIFIED;
        $updatedResponses[0]['items'][0]['note'] = 'Temuan dikonfirmasi bersama';
        $updatedResponses[0]['items'][] = [
            'id'        => null,
            'label'     => 'Pengecekan manual dokumen rekonsiliasi tambahan',
            'answer'    => AuditChecklist::ANSWER_VERIFIED,
            'note'      => '',
            'is_manual' => true,
        ];

        $this->actingAs($userTwo)
            ->put(route('audit-checklists.update', $checklist->id), [
                'checklist_template_id' => $financeTpl->id,
                'target_type'           => AuditChecklist::TARGET_BUSINESS_ENTITY,
                'business_entity_id'    => $entityCs->id,
                'business_entity'       => $entityCs->legal_name,
                'check_date'            => '2026-12-05',
                'auditor_name'          => $userOne->name,
                'status'                => AuditChecklist::STATUS_COMPLETED,
                'responses'             => $updatedResponses,
            ])
            ->assertRedirect();

        // Both users see identical shared result & full 2-entry history
        $this->actingAs($userOne)
            ->get(route('audit-checklists.show', $checklist->id))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('AuditChecklists/Show')
                ->has('checklist.histories', 2)
                ->where('checklist.histories.0.user_name', 'Auditor Kedua')
                ->where('checklist.histories.0.action', 'UPDATED')
                ->where('checklist.histories.1.action', 'CREATED')
            );
    }
}
