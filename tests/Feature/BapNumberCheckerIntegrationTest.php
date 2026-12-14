<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\AuditDocument;
use App\Models\Bap;
use App\Models\BapNumber;
use App\Models\BusinessEntity;
use App\Models\Finding;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BapNumberCheckerIntegrationTest extends TestCase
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

    public function test_creating_bap_auto_syncs_to_bap_numbers_with_team_and_attachment_link(): void
    {
        $admin = $this->member('admin');
        $entity = BusinessEntity::firstOrCreate(
            ['name' => 'CV. COMPLETE SELULAR'],
            [
                'legal_name'  => 'CV. COMPLETE SELULAR',
                'letter_code' => 'CS',
                'is_active'   => true,
            ]
        );
        $store = Store::create([
            'code'            => 'TJW2',
            'name'            => 'CS JATIWANGI 2',
            'business_entity' => 'CV. COMPLETE SELULAR',
        ]);

        $this->actingAs($admin)
            ->post(route('bap.store'), [
                'business_entity_id' => $entity->id,
                'store_id'           => $store->id,
                'subject'            => 'HASIL PEMERIKSAAN INVENTORY STOCK',
                'location_label'     => 'PADA TOKO CS JATIWANGI 2',
                'bap_date'           => '2026-12-10',
                'city'               => 'Cirebon',
                'intro_text'         => 'Pada hari Kamis dilakukan pemeriksaan stok.',
                'table_template'     => 'unit_acc',
                'total_loss'         => 150000,
                'auditor_name'       => 'Naufal Ghiyats',
                'auditor_position'   => 'Team Internal Audit',
                'responsibles'       => [
                    ['name' => 'Rian Kusnandar', 'position' => 'Kepala Toko', 'percentage' => 60, 'sign' => true],
                    ['name' => 'Bayu Aprianto', 'position' => 'Staff Toko', 'percentage' => 40, 'sign' => true],
                ],
            ])
            ->assertRedirect();

        $bap = Bap::latest('id')->firstOrFail();
        $bapNumber = BapNumber::where('bap_id', $bap->id)->with('nbhItems')->firstOrFail();

        $this->assertSame($bap->number, $bapNumber->formatted_bap_number);
        $this->assertSame('CV. COMPLETE SELULAR', $bapNumber->resolvedBankEntity());
        $this->assertSame('CV. COMPLETE SELULAR', $bapNumber->resolvedSalaryEntity());
        $this->assertSame('TJW2', $bapNumber->store_code);
        $this->assertSame('CS JATIWANGI 2', $bapNumber->location_name);
        $this->assertSame('DESEMBER', $bapNumber->period_label);
        $this->assertSame(BapNumber::STATUS_PENDING, $bapNumber->status);
        $this->assertCount(2, $bapNumber->nbhItems);
        $this->assertSame('Rian Kusnandar', $bapNumber->nbhItems[0]->employee_name);
        $this->assertEquals(90000.0, (float) $bapNumber->nbhItems[0]->amount);
        $this->assertEquals(60000.0, (float) $bapNumber->nbhItems[1]->amount);
        $this->assertSame(route('bap.show', $bap->id), $bapNumber->effectiveAttachmentUrl());
    }

    public function test_checker_can_assign_entities_salary_burden_and_export_nbh_excel(): void
    {
        $checker = $this->member('admin');
        $entity = BusinessEntity::firstOrCreate(
            ['name' => 'PT. MEDIA SELULAR INDONESIA'],
            [
                'legal_name'  => 'PT. MEDIA SELULAR INDONESIA',
                'letter_code' => 'MSI',
                'is_active'   => true,
            ]
        );

        $bap = Bap::create([
            'number'             => '390/INTERNAL AUDIT/MSI/XII/2026',
            'sequence'           => 390,
            'year'               => 2026,
            'business_entity_id' => $entity->id,
            'subject'            => 'AUDIT BIAYA T-JAMBI',
            'location_label'     => 'T-JAMBI',
            'bap_date'           => '2026-12-10',
            'city'               => 'Cirebon',
            'intro_text'         => 'Pemeriksaan operasional.',
            'total_loss'         => 205000,
            'responsibles'       => [
                ['name' => 'Ayub Revaldi', 'position' => 'Staff', 'percentage' => 100, 'amount' => 205000],
            ],
            'auditor_name'       => 'Eha',
            'auditor_position'   => 'Team Internal Audit',
            'created_by'         => $checker->id,
        ]);

        $bapNumber = BapNumber::syncFromBap($bap);

        // Before checker fills refnote manually, Excel REFNOTE column stays empty (does not fallback to purpose)
        $preExportResponse = $this->actingAs($checker)->get(route('bap-numbers.export-excel'));
        $preExportResponse->assertOk();
        $preSpreadsheet = IOFactory::load($preExportResponse->getFile()->getPathname());
        $preNbhSheet = $preSpreadsheet->getSheetByName('REKAP NBH');
        $this->assertNull($bapNumber->refnote);
        $this->assertSame('', (string) $preNbhSheet->getCell('H2')->getValue());

        $fullReceiptText = "Gudang: TBBK\nKSR :RADIT       FKT:0000046444\nCUST:NBH         SLS:-\n===================================\n29020228 OASE FLEXIBLE ANTI-BLUE\n 2 UNT   14,968      29,935\n:: BAP Nomor :390/INTERNAL AUDIT/MSI/XII/2026\n   T O T A L         6,933\n===================================";

        // Checker fills NBH columns & cross-entity salary burden
        $this->actingAs($checker)
            ->put(route('bap-numbers.checker', $bapNumber), [
                'bank_burden_entity'   => 'PT. MEDIA SELULAR INDONESIA',
                'salary_burden_entity' => 'CSN',
                'so_result_types'      => ['NBH'],
                'location_name'        => 'T-JAMBI',
                'refnote'              => 'RET-T-JAMBI',
                'receipt_proof'        => $fullReceiptText,
                'nominal'              => 205000,
                'hrd_pic'              => 'PAK SANDY',
                'period_label'         => 'DESEMBER',
                'is_checked'           => true,
                'nbh_items'            => [
                    [
                        'nik'                  => '2024.09.17.03',
                        'employee_name'        => 'AYUB REVALDI WIBOWO',
                        'amount'               => 150000,
                        'salary_burden_entity' => 'CSN',
                        'notes'                => 'RESIGN 2026-10-08',
                    ],
                    [
                        'nik'                  => '2025.12.01.01',
                        'employee_name'        => 'CANDRA GUNAWAN',
                        'amount'               => 55000,
                        'salary_burden_entity' => 'PT. MEDIA SELULAR INDONESIA',
                        'notes'                => 'Cicil gaji',
                    ],
                ],
            ])
            ->assertRedirect();

        $bapNumber->refresh();
        $this->assertTrue($bapNumber->is_checked);
        $this->assertSame(BapNumber::STATUS_SELESAI, $bapNumber->status);
        $this->assertSame('PAK SANDY', $bapNumber->hrd_pic);

        // Updating source BAP preserves checker's salary_burden_entity & nbhItems
        $bap->update(['subject' => 'AUDIT BIAYA T-JAMBI REVISI']);
        BapNumber::syncFromBap($bap->fresh());

        $bapNumber->refresh();
        $this->assertSame('AUDIT BIAYA T-JAMBI REVISI', $bapNumber->purpose);
        $this->assertSame('CSN', $bapNumber->salary_burden_entity);
        $this->assertCount(2, $bapNumber->nbhItems);

        // Page props compute grouped salaryRecap per BEBAN GAJI
        $this->actingAs($checker)
            ->get(route('bap-numbers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BapNumbers/Index')
                ->where('items.0.id', $bapNumber->id)
                ->where('salaryRecap.0.salary_entity', 'CSN')
                ->where('salaryRecap.0.total_amount', 150000)
                ->where('salaryRecap.1.salary_entity', 'PT. MEDIA SELULAR INDONESIA')
                ->where('salaryRecap.1.total_amount', 55000)
            );

        // Export Excel generates REKAP NBH + NOMER BAP AUDIT sheets
        $response = $this->actingAs($checker)
            ->get(route('bap-numbers.export-excel'));

        $response->assertOk();
        $file = $response->getFile();
        $spreadsheet = IOFactory::load($file->getPathname());

        $this->assertSame(['REKAP NBH', 'NOMER BAP AUDIT'], $spreadsheet->getSheetNames());
        $nbhSheet = $spreadsheet->getSheetByName('REKAP NBH');
        $this->assertSame('INPUTAN BEBAN BANK NBH', $nbhSheet->getCell('C1')->getValue());
        $this->assertSame('BEBAN GAJI', $nbhSheet->getCell('D1')->getValue());
        $this->assertSame('RET-T-JAMBI', $nbhSheet->getCell('H2')->getValue());
        $this->assertSame($fullReceiptText, $nbhSheet->getCell('J2')->getValue());
        $this->assertSame('AYUB REVALDI WIBOWO', $nbhSheet->getCell('P2')->getValue());
        $this->assertEquals(150000.0, (float) $nbhSheet->getCell('Q2')->getValue());
        $this->assertSame('CANDRA GUNAWAN', $nbhSheet->getCell('P3')->getValue());
    }

    public function test_uploading_bap_audit_document_auto_syncs_to_bap_numbers(): void
    {
        Storage::fake('local');
        config(['filesystems.default' => 'local']);

        $auditor = $this->member('auditor');
        $category = AuditCategory::create(['name' => 'Distribusi', 'code' => 'DIST', 'is_active' => true]);
        $store = Store::create([
            'code'            => '#HPMMDN, GMMDN',
            'name'            => 'DEPO MEDAN',
            'business_entity' => 'PT. MEDIA SELULAR INDONESIA',
        ]);
        $audit = Audit::create([
            'audit_number' => 'AUD-DIS/VIR/006/XI/2026',
            'category_id'  => $category->id,
            'audit_date'   => '2026-11-24',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
        ]);

        $this->actingAs($auditor)
            ->post(route('auditor.audits.documents.store', $audit), [
                'document_type' => 'BAP',
                'title'         => 'BAP GUDANG MEDAN MSI 24-11-2026',
                'file'          => UploadedFile::fake()->create('MSI191 BAP GUDANG MEDAN 24-11-2026.pdf', 100, 'application/pdf'),
                'notes'         => 'NBH Rp.135.581,88',
            ])
            ->assertRedirect();

        $doc = AuditDocument::latest('id')->firstOrFail();
        $bapNumber = BapNumber::where('audit_document_id', $doc->id)->firstOrFail();

        $this->assertSame('PT. MEDIA SELULAR INDONESIA', $bapNumber->primary_business_entity);
        $this->assertSame(191, (int) $bapNumber->bap_number);
        $this->assertSame('191/INTERNAL AUDIT/MSI/XI/2026', $bapNumber->formatted_bap_number);
        $this->assertSame('DEPO MEDAN', $bapNumber->location_name);
        $this->assertEquals(135581.88, (float) $bapNumber->nominal);
        $this->assertSame('NOVEMBER', $bapNumber->period_label);
        $this->assertSame('MSI191 BAP GUDANG MEDAN 24-11-2026.pdf', $bapNumber->effectiveAttachmentLabel());

        // Upload LHP document to the same audit + add a Finding later (simulating NBH added after BAP)
        $bapNumber->update(['nominal' => 0]);
        Finding::create([
            'audit_id'       => $audit->id,
            'category_id'    => $category->id,
            'finding'        => 'Selisih stok depo Medan',
            'recommendation' => 'Tindak lanjut gudang',
            'loss_amount'    => 135581.88,
            'severity'       => Finding::SEVERITY_MINOR,
            'status'         => Finding::STATUS_OPEN,
        ]);
        $this->actingAs($auditor)
            ->post(route('auditor.audits.documents.store', $audit), [
                'document_type' => 'LHP',
                'title'         => 'LHP GUDANG MEDAN MSI 24-11-2026',
                'file'          => UploadedFile::fake()->create('LHP_GUDANG_MEDAN.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        // Top BAP menu (/bap) receives full registry payload including LHP link & auto-synced NBH from My Audit
        $this->actingAs($auditor)
            ->get(route('bap.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Bap/Index')
                ->where('registry.canManageChecker', false)
                ->where('registry.items.0.id', $bapNumber->id)
                ->where('registry.items.0.formatted_bap_number', '191/INTERNAL AUDIT/MSI/XI/2026')
                ->where('registry.items.0.audit_category_name', 'Distribusi')
                ->where('registry.items.0.lhp_name', 'LHP_GUDANG_MEDAN.pdf')
                ->where('registry.items.0.nominal', 135581.88)
            );

        // Preview endpoint supports ?doc=lhp
        $this->actingAs($auditor)
            ->get(route('bap-numbers.preview', ['bapNumber' => $bapNumber->id, 'doc' => 'lhp']))
            ->assertOk();

        // Filtering by audit_category_id returns matching BAP and excludes other categories
        $otherCategory = AuditCategory::create(['name' => 'Audit Finance', 'is_active' => true]);

        $this->actingAs($auditor)
            ->get(route('bap.index', ['audit_category_id' => $category->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Bap/Index')
                ->has('registry.items', 1)
                ->where('registry.items.0.id', $bapNumber->id)
            );

        $this->actingAs($auditor)
            ->get(route('bap.index', ['audit_category_id' => $otherCategory->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Bap/Index')
                ->has('registry.items', 0)
            );

        // Filtering by exact BAP number and range works accurately
        $this->actingAs($auditor)
            ->get(route('bap.index', ['bap_number' => '191']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Bap/Index')
                ->has('registry.items', 1)
                ->where('registry.items.0.id', $bapNumber->id)
            );

        $this->actingAs($auditor)
            ->get(route('bap.index', ['bap_number' => '190-195']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Bap/Index')
                ->has('registry.items', 1)
            );

        $this->actingAs($auditor)
            ->get(route('bap.index', ['bap_number' => '999']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Bap/Index')
                ->has('registry.items', 0)
            );
    }

    public function test_non_admin_can_view_nbh_but_cannot_edit_or_save_checker(): void
    {
        $admin = $this->member('admin');
        $coordinator = $this->member('coordinator');
        $auditor = $this->member('auditor');

        $bapNumber = BapNumber::create([
            'bap_date'                => '2026-12-10',
            'business_entities'       => ['CV. COMPLETE SELULAR'],
            'primary_business_entity' => 'CV. COMPLETE SELULAR',
            'bank_burden_entity'      => 'CV. COMPLETE SELULAR',
            'salary_burden_entity'    => 'CV. COMPLETE SELULAR',
            'bap_number'              => 401,
            'formatted_bap_number'    => '401/INTERNAL AUDIT/CS/XII/2026',
            'pic'                     => 'Radit',
            'purpose'                 => 'STOCK OPNAME',
            'so_result_types'         => ['NBH'],
            'nominal'                 => 50000,
            'status'                  => BapNumber::STATUS_PENDING,
            'created_by'              => $admin->id,
        ]);

        // Non-admin can view /bap and /nomor-bap-audit, but cannot create BAP, export recap Excel, or edit/delete NBH
        foreach ([$coordinator, $auditor] as $viewer) {
            $this->actingAs($viewer)
                ->get(route('bap-numbers.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('BapNumbers/Index')
                    ->where('canManageChecker', false)
                );

            $this->actingAs($viewer)
                ->get(route('bap-numbers.export-excel'))
                ->assertForbidden();

            $this->actingAs($viewer)
                ->get(route('bap.create'))
                ->assertForbidden();

            $this->actingAs($viewer)
                ->post(route('bap.store'), [])
                ->assertForbidden();

            // Non-admin is forbidden from filling/editing/deleting/syncing NBH
            $this->actingAs($viewer)
                ->put(route('bap-numbers.checker', $bapNumber), [
                    'bank_burden_entity'   => 'CV. COMPLETE SELULAR',
                    'salary_burden_entity' => 'CV. COMPLETE SELULAR',
                    'nominal'              => 50000,
                    'is_checked'           => true,
                ])
                ->assertForbidden();

            $this->actingAs($viewer)
                ->delete(route('bap-numbers.destroy', $bapNumber))
                ->assertForbidden();

            $this->actingAs($viewer)
                ->post(route('bap-numbers.sync-baps'))
                ->assertForbidden();
        }

        // Admin receives canManageChecker = true
        $this->actingAs($admin)
            ->get(route('bap.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Bap/Index')
                ->where('registry.canManageChecker', true)
            );
    }

    public function test_audit_without_uploaded_lhp_generates_live_lhp_pdf_from_my_audit(): void
    {
        Storage::fake('local');
        config(['filesystems.default' => 'local']);

        $staff = $this->member('auditor');
        $otherViewer = $this->member('auditor');
        $financeCategory = AuditCategory::create(['name' => 'Audit Finance', 'is_active' => true]);
        $entity = BusinessEntity::firstOrCreate(
            ['name' => 'CV. COMPLETE SELULAR'],
            [
                'legal_name'  => 'CV. COMPLETE SELULAR',
                'letter_code' => 'CS',
                'is_active'   => true,
            ]
        );
        $store = Store::create([
            'code'            => 'HO-CRB',
            'name'            => 'Head Office Cirebon',
            'business_entity' => 'CV. COMPLETE SELULAR',
        ]);
        $audit = Audit::create([
            'audit_number' => '416/INTERNAL AUDIT/AF/XII/2026',
            'category_id'  => $financeCategory->id,
            'audit_date'   => '2026-12-09',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $store->id,
            'auditor_id'   => $staff->id,
        ]);

        // Audit Finance only uploads BAP (no uploaded LHP document)
        $this->actingAs($staff)
            ->post(route('auditor.audits.documents.store', $audit), [
                'document_type' => 'BAP',
                'title'         => 'BAP AUDIT FINANCE 416',
                'file'          => UploadedFile::fake()->create('AF_416_BAP.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $bapNumber = BapNumber::where('formatted_bap_number', '416/INTERNAL AUDIT/AF/XII/2026')->firstOrFail();

        $this->actingAs($otherViewer)
            ->get(route('bap-numbers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BapNumbers/Index')
                ->where('items.0.id', $bapNumber->id)
                ->where('items.0.lhp_preview_type', 'pdf')
                ->where('items.0.lhp_preview_available', true)
                ->where('items.0.lhp_url', route('bap-numbers.preview', ['bapNumber' => $bapNumber->id, 'doc' => 'lhp']))
            );

        // Generated LHP PDF streams inline even for another audit team member viewing /nomor-bap-audit
        $pdfResponse = $this->actingAs($otherViewer)
            ->get(route('bap-numbers.preview', ['bapNumber' => $bapNumber->id, 'doc' => 'lhp']));

        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));
    }

    public function test_receipt_proof_in_my_audit_syncs_two_way_with_bap_register(): void
    {
        Storage::fake('local');
        config(['filesystems.default' => 'local']);

        $admin = $this->member('admin');
        $auditor = $this->member('auditor');
        $category = AuditCategory::create(['name' => 'Audit Retail', 'code' => 'RET', 'is_active' => true]);
        $store = Store::create([
            'code'            => 'CS-BBN',
            'name'            => 'CS BABAKAN',
            'business_entity' => 'CV. COMPLETE SELULAR',
        ]);
        $audit = Audit::create([
            'audit_number' => 'AUD-RET/OPR/012/XII/2026',
            'category_id'  => $category->id,
            'audit_date'   => '2026-12-12',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
        ]);

        $initialReceipt = "COMPLETE SELULAR BABAKAN\nFKT:0000046444\nTOTAL 37.000";

        // 1. Upload BAP in My Audits with Bukti Penyetrukan -> auto-generated into bap_numbers
        $this->actingAs($auditor)
            ->post(route('auditor.audits.documents.store', $audit), [
                'document_type' => 'BAP',
                'title'         => 'BAP CS BABAKAN 12-12-2026',
                'file'          => UploadedFile::fake()->create('CS346 BAP CS BABAKAN.pdf', 100, 'application/pdf'),
                'receipt_proof' => $initialReceipt,
            ])
            ->assertRedirect();

        $doc = AuditDocument::latest('id')->firstOrFail();
        $bapNumber = BapNumber::where('audit_document_id', $doc->id)->firstOrFail();

        $this->assertSame($initialReceipt, $doc->receipt_proof);
        $this->assertSame($initialReceipt, $bapNumber->receipt_proof);

        // 2. Edit Bukti Penyetrukan from My Audits -> updates both audit_documents & bap_numbers
        $updatedFromAudit = "COMPLETE SELULAR BABAKAN\nFKT:0000046555\nTOTAL 42.000";
        $this->actingAs($auditor)
            ->patch(route('auditor.documents.receipt-proof.update', $doc), [
                'receipt_proof' => $updatedFromAudit,
            ])
            ->assertRedirect();

        $doc->refresh();
        $bapNumber->refresh();
        $this->assertSame($updatedFromAudit, $doc->receipt_proof);
        $this->assertSame($updatedFromAudit, $bapNumber->receipt_proof);

        // 3. Edit Bukti Penyetrukan from Checker NBH (admin) -> syncs back to My Audits document
        $updatedFromChecker = "COMPLETE SELULAR BABAKAN\nFKT:0000046999\nTOTAL 42.000";
        $this->actingAs($admin)
            ->put(route('bap-numbers.checker', $bapNumber), [
                'bank_burden_entity'   => 'CV. COMPLETE SELULAR',
                'salary_burden_entity' => 'CV. COMPLETE SELULAR',
                'so_result_types'      => ['NBH'],
                'receipt_proof'        => $updatedFromChecker,
                'nominal'              => 42000,
                'nbh_items'            => [
                    [
                        'employee_name' => 'BUDI SANTOSO',
                        'amount'        => 42000,
                    ],
                ],
            ])
            ->assertRedirect();

        $doc->refresh();
        $bapNumber->refresh();
        $this->assertSame($updatedFromChecker, $bapNumber->receipt_proof);
        $this->assertSame($updatedFromChecker, $doc->receipt_proof);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }
}
