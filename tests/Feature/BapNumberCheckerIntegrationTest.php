<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\AuditDocument;
use App\Models\Bap;
use App\Models\BapNumber;
use App\Models\BapRevisionNote;
use App\Models\BusinessEntity;
use App\Models\Finding;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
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
        $this->assertSame('', (string) $preNbhSheet->getCell('J2')->getValue());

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
        $this->assertSame('NO. URUT BAP', $nbhSheet->getCell('B1')->getValue());
        $this->assertSame('DIVISI', $nbhSheet->getCell('C1')->getValue());
        $this->assertSame('INPUTAN BEBAN BANK NBH', $nbhSheet->getCell('E1')->getValue());
        $this->assertSame('BEBAN GAJI', $nbhSheet->getCell('F1')->getValue());
        $this->assertEquals((int) $bapNumber->bap_number, (int) $nbhSheet->getCell('B2')->getValue());
        $this->assertEquals((int) $bapNumber->bap_number, (int) $nbhSheet->getCell('B3')->getValue());
        $this->assertSame('RET-T-JAMBI', $nbhSheet->getCell('J2')->getValue());
        $this->assertSame($fullReceiptText, $nbhSheet->getCell('L2')->getValue());
        $this->assertSame('AYUB REVALDI WIBOWO', $nbhSheet->getCell('R2')->getValue());
        $this->assertEquals(150000.0, (float) $nbhSheet->getCell('S2')->getValue());
        $this->assertSame('CANDRA GUNAWAN', $nbhSheet->getCell('R3')->getValue());

        $regSheet = $spreadsheet->getSheetByName('NOMER BAP AUDIT');
        $this->assertSame('DIVISI', $regSheet->getCell('C4')->getValue());
        $this->assertSame('NOMER BAP', $regSheet->getCell('F4')->getValue());
        $this->assertEquals((int) $bapNumber->bap_number, (int) $regSheet->getCell('F5')->getValue());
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

    public function test_date_range_45d_and_custom_filter_apply_to_list_and_excel_export(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 13, 0, 0, 'Asia/Jakarta'));

        $admin = $this->member('admin');

        $inside45 = BapNumber::create([
            'bap_date'                => '2026-11-05', // 41 days ago -> included in 45d
            'business_entities'       => ['CV. COMPLETE SELULAR'],
            'primary_business_entity' => 'CV. COMPLETE SELULAR',
            'bank_burden_entity'      => 'CV. COMPLETE SELULAR',
            'salary_burden_entity'    => 'CV. COMPLETE SELULAR',
            'bap_number'              => 501,
            'formatted_bap_number'    => '501/INTERNAL AUDIT/CS/XI/2026',
            'pic'                     => 'Solekha',
            'location_name'           => 'CS TEST A',
            'purpose'                 => 'Dalam 45 hari',
            'nominal'                 => 50000,
            'status'                  => BapNumber::STATUS_PENDING,
            'created_by'              => $admin->id,
        ]);

        $boundary45 = BapNumber::create([
            'bap_date'                => '2026-11-01', // exactly 45 days ago -> included in 45d
            'business_entities'       => ['CV. COMPLETE SELULAR'],
            'primary_business_entity' => 'CV. COMPLETE SELULAR',
            'bank_burden_entity'      => 'CV. COMPLETE SELULAR',
            'salary_burden_entity'    => 'CV. COMPLETE SELULAR',
            'bap_number'              => 502,
            'formatted_bap_number'    => '502/INTERNAL AUDIT/CS/XI/2026',
            'pic'                     => 'Solekha',
            'location_name'           => 'CS TEST B',
            'purpose'                 => 'Tepat 45 hari',
            'nominal'                 => 25000,
            'status'                  => BapNumber::STATUS_SELESAI,
            'created_by'              => $admin->id,
        ]);

        $outside45 = BapNumber::create([
            'bap_date'                => '2026-10-31', // 46 days ago -> excluded from 45d
            'business_entities'       => ['CV. COMPLETE SELULAR'],
            'primary_business_entity' => 'CV. COMPLETE SELULAR',
            'bank_burden_entity'      => 'CV. COMPLETE SELULAR',
            'salary_burden_entity'    => 'CV. COMPLETE SELULAR',
            'bap_number'              => 503,
            'formatted_bap_number'    => '503/INTERNAL AUDIT/CS/X/2026',
            'pic'                     => 'Solekha',
            'location_name'           => 'CS TEST C',
            'purpose'                 => 'Lebih dari 45 hari',
            'nominal'                 => 90000,
            'status'                  => BapNumber::STATUS_PENDING,
            'created_by'              => $admin->id,
        ]);

        // 45d preset returns only the 2 records within 45 days back
        $this->actingAs($admin)
            ->get(route('bap-numbers.index', ['date_range' => '45d']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BapNumbers/Index')
                ->where('filters.date_range', '45d')
                ->has('items', 2)
                ->where('items.0.id', $inside45->id)
                ->where('items.1.id', $boundary45->id)
            );

        // Custom range returns only the older record
        $this->actingAs($admin)
            ->get(route('bap-numbers.index', [
                'date_range' => 'custom',
                'date_from'  => '2026-10-01',
                'date_to'    => '2026-10-31',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BapNumbers/Index')
                ->has('items', 1)
                ->where('items.0.id', $outside45->id)
            );

        // Excel export with 45d preset reflects filtered rows and filename tag
        $exportResponse = $this->actingAs($admin)
            ->get(route('bap-numbers.export-excel', ['date_range' => '45d']))
            ->assertOk();

        $this->assertStringContainsString('_45_HARI_', (string) $exportResponse->headers->get('content-disposition'));

        $file = $exportResponse->baseResponse->getFile();
        $spreadsheet = IOFactory::load($file->getPathname());
        $nbhSheet = $spreadsheet->getSheetByName('REKAP NBH');
        $this->assertSame('501/INTERNAL AUDIT/CS/XI/2026', $nbhSheet->getCell('I2')->getValue());
        $this->assertSame('502/INTERNAL AUDIT/CS/XI/2026', $nbhSheet->getCell('I3')->getValue());
        $this->assertNull($nbhSheet->getCell('I4')->getValue());

        // Sequence Excel export (type=sequence) exports clean NOMOR URUT BAP sheet with numeric NO URUT BAP
        $seqResponse = $this->actingAs($admin)
            ->get(route('bap-numbers.export-excel', ['date_range' => '45d', 'type' => 'sequence', 'sort_by' => 'bap_number', 'sort_dir' => 'asc']))
            ->assertOk();

        $this->assertStringContainsString('NOMOR_URUT_BAP_45_HARI_', (string) $seqResponse->headers->get('content-disposition'));

        $seqSpreadsheet = IOFactory::load($seqResponse->baseResponse->getFile()->getPathname());
        $this->assertSame(['NOMOR URUT BAP'], $seqSpreadsheet->getSheetNames());
        $seqSheet = $seqSpreadsheet->getSheetByName('NOMOR URUT BAP');
        $this->assertSame('NO URUT BAP', $seqSheet->getCell('B4')->getValue());
        $this->assertEquals(501, (int) $seqSheet->getCell('B5')->getValue());
        $this->assertEquals(502, (int) $seqSheet->getCell('B6')->getValue());

        Carbon::setTestNow();
    }

    public function test_bap_register_exposes_and_filters_coordinator_approval_status_separately_from_checker_status(): void
    {
        Storage::fake('local');
        config(['filesystems.default' => 'local']);

        $admin = $this->member('admin');
        $auditor = $this->member('auditor');
        $coordinator = $this->member('coordinator');
        $coordinator->update(['name' => 'Ahmad Ramdhani']);

        $category = AuditCategory::create(['name' => 'Audit Retail', 'code' => 'RET', 'is_active' => true]);
        $coordinator->auditCategories()->sync([$category->id]);

        $store = Store::create([
            'code'            => 'CS-JTW',
            'name'            => 'CS JATIWANGI',
            'business_entity' => 'CV. COMPLETE SELULAR',
        ]);

        // Audit 1: waiting for coordinator approval (PENDING closure request)
        $pendingAudit = Audit::create([
            'audit_number' => '354/INTERNAL AUDIT/CS/XII/2026',
            'category_id'  => $category->id,
            'audit_date'   => '2026-12-15',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
        ]);
        $pendingAudit->closureRequests()->create([
            'requested_by' => $auditor->id,
            'token'        => 'tok-pending-354',
            'status'       => 'PENDING',
        ]);

        $this->actingAs($auditor)
            ->post(route('auditor.audits.documents.store', $pendingAudit), [
                'document_type' => 'BAP',
                'title'         => 'BAP CS JATIWANGI 354',
                'file'          => UploadedFile::fake()->create('CS354_BAP.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        // Audit 2: already approved/closed by coordinator
        $approvedAudit = Audit::create([
            'audit_number' => '355/INTERNAL AUDIT/CS/XII/2026',
            'category_id'  => $category->id,
            'audit_date'   => '2026-12-16',
            'status'       => 'CLOSED',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
        ]);
        $approvedAudit->closureRequests()->create([
            'requested_by' => $auditor->id,
            'token'        => 'tok-approved-355',
            'status'       => 'APPROVED',
            'reviewed_by'  => $coordinator->id,
            'reviewed_at'  => now(),
        ]);

        $this->actingAs($auditor)
            ->post(route('auditor.audits.documents.store', $approvedAudit), [
                'document_type' => 'BAP',
                'title'         => 'BAP CS JATIWANGI 355',
                'file'          => UploadedFile::fake()->create('CS355_BAP.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        // Both BAPs appear for Bu Ekka (admin), with accurate summary & coordinator names
        $this->actingAs($admin)
            ->get(route('bap-numbers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BapNumbers/Index')
                ->where('summary.total', 2)
                ->where('summary.coordinator_unapproved', 1)
                ->where('summary.coordinator_pending', 1)
                ->where('summary.coordinator_approved', 1)
            );

        // Filtering coordinator_status=UNAPPROVED returns only the stuck BAP with coordinator name
        $this->actingAs($admin)
            ->get(route('bap-numbers.index', ['coordinator_status' => 'UNAPPROVED']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BapNumbers/Index')
                ->has('items', 1)
                ->where('items.0.coordinator_status', 'PENDING')
                ->where('items.0.coordinator_names.0', 'Ahmad Ramdhani')
                ->where('items.0.status', BapNumber::STATUS_PENDING)
            );

        // Sequence Excel export respects coordinator_status=UNAPPROVED and includes STATUS KOORDINATOR & KOORDINATOR columns
        $seqResponse = $this->actingAs($admin)
            ->get(route('bap-numbers.export-excel', ['type' => 'sequence', 'coordinator_status' => 'UNAPPROVED']))
            ->assertOk();

        $seqSheet = IOFactory::load($seqResponse->baseResponse->getFile()->getPathname())
            ->getSheetByName('NOMOR URUT BAP');
        $this->assertSame('STATUS KOORDINATOR', $seqSheet->getCell('M4')->getValue());
        $this->assertSame('KOORDINATOR', $seqSheet->getCell('N4')->getValue());
        $this->assertSame('Menunggu', $seqSheet->getCell('M5')->getValue());
        $this->assertSame('Ahmad Ramdhani', $seqSheet->getCell('N5')->getValue());
        $this->assertSame('TOTAL (1 BAP)', $seqSheet->getCell('A6')->getValue());
    }

    public function test_audit_with_bap_formatted_number_auto_syncs_even_without_uploaded_bap_file_and_dedups_when_uploaded_later(): void
    {
        Storage::fake('local');
        config(['filesystems.default' => 'local']);

        $admin = $this->member('admin');
        $auditor = $this->member('auditor');
        $auditor->update(['name' => 'Sri Rayta Lestari']);

        $financeCategory = AuditCategory::create(['name' => 'Audit Finance', 'code' => 'AF', 'is_active' => true]);
        $store = Store::create([
            'code'            => 'CS-SND',
            'name'            => 'CS SINDANG',
            'business_entity' => 'CV. COMPLETE SELULAR',
        ]);

        // Audit Finance with BAP-formatted audit_number & NBH Rp 62.500, NO BAP document uploaded yet
        $audit = Audit::create([
            'audit_number' => '408/INTERNAL AUDIT/AF/XII/2026',
            'category_id'  => $financeCategory->id,
            'audit_date'   => '2026-12-10',
            'status'       => 'CLOSED',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
        ]);

        Finding::create([
            'audit_id'       => $audit->id,
            'category_id'    => $financeCategory->id,
            'finding'        => 'Terdapat salah nilai pengeklaiman dan kelebihan klaim Insentif periode Oktober 2026 sebesar Rp62.500,-',
            'recommendation' => 'Koreksi klaim insentif',
            'loss_amount'    => 62500,
            'severity'       => Finding::SEVERITY_MINOR,
            'status'         => Finding::STATUS_CLOSED,
        ]);

        // Visiting Nomor BAP Audit with Audit Finance filter automatically generates and displays 408
        $this->actingAs($admin)
            ->get(route('bap-numbers.index', ['audit_category_id' => $financeCategory->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BapNumbers/Index')
                ->has('items', 1)
                ->where('items.0.bap_number', 408)
                ->where('items.0.formatted_bap_number', '408/INTERNAL AUDIT/AF/XII/2026')
                ->where('items.0.bank_burden_entity', 'AUDIT FINANCE')
                ->where('items.0.location_display', 'CS SINDANG')
                ->where('items.0.pic', 'Sri Rayta Lestari')
                ->where('items.0.nominal', 62500)
                ->where('items.0.coordinator_status', 'APPROVED')
                ->where('items.0.lhp_preview_available', true)
            );

        // If auditor later uploads a BAP PDF for audit 408, it links to the existing record without duplicating
        $this->actingAs($auditor)
            ->post(route('auditor.audits.documents.store', $audit), [
                'document_type' => 'BAP',
                'title'         => 'BAP AF 408 CS SINDANG',
                'file'          => UploadedFile::fake()->create('AF408_BAP.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->assertSame(1, BapNumber::where('formatted_bap_number', '408/INTERNAL AUDIT/AF/XII/2026')->count());
        $linked = BapNumber::where('formatted_bap_number', '408/INTERNAL AUDIT/AF/XII/2026')->firstOrFail();
        $this->assertNotNull($linked->audit_document_id);
        $this->assertEquals(62500.0, (float) $linked->nominal);
    }

    public function test_multi_select_business_entity_filter_applies_to_list_and_excel_export(): void
    {
        $admin = $this->member('admin');

        $bapCs = BapNumber::create([
            'bap_date'                => '2026-12-10',
            'business_entities'       => ['CV. COMPLETE SELULAR'],
            'primary_business_entity' => 'CV. COMPLETE SELULAR',
            'bank_burden_entity'      => 'CV. COMPLETE SELULAR',
            'salary_burden_entity'    => 'CV. COMPLETE SELULAR',
            'bap_number'              => 601,
            'formatted_bap_number'    => '601/INTERNAL AUDIT/CS/XII/2026',
            'pic'                     => 'Yusril',
            'location_name'           => 'CS SINDANG',
            'purpose'                 => 'SO Rutin',
            'nominal'                 => 15000,
            'status'                  => BapNumber::STATUS_PENDING,
            'created_by'              => $admin->id,
        ]);

        $bapAutoEv = BapNumber::create([
            'bap_date'                => '2026-12-11',
            'business_entities'       => ['AUTOEV'],
            'primary_business_entity' => 'AUTOEV',
            'bank_burden_entity'      => 'AUTOEV',
            'salary_burden_entity'    => 'AUTOEV',
            'bap_number'              => 602,
            'formatted_bap_number'    => '602/INTERNAL AUDIT/EV/XII/2026',
            'pic'                     => 'Faisal',
            'location_name'           => 'AUTO EV SINDANG',
            'purpose'                 => 'SO Rutin',
            'nominal'                 => 25000,
            'status'                  => BapNumber::STATUS_PENDING,
            'created_by'              => $admin->id,
        ]);

        BapNumber::create([
            'bap_date'                => '2026-12-12',
            'business_entities'       => ['PT. MEDIA SELULAR INDONESIA'],
            'primary_business_entity' => 'PT. MEDIA SELULAR INDONESIA',
            'bank_burden_entity'      => 'PT. MEDIA SELULAR INDONESIA',
            'salary_burden_entity'    => 'PT. MEDIA SELULAR INDONESIA',
            'bap_number'              => 603,
            'formatted_bap_number'    => '603/INTERNAL AUDIT/MSI/XII/2026',
            'pic'                     => 'Solekha',
            'location_name'           => 'DEPO LAMPUNG',
            'purpose'                 => 'SO Rutin',
            'nominal'                 => 35000,
            'status'                  => BapNumber::STATUS_PENDING,
            'created_by'              => $admin->id,
        ]);

        $multiFilter = 'CV. COMPLETE SELULAR||AUTOEV';

        // List returns only CV. COMPLETE SELULAR & AUTOEV (excludes PT. MEDIA SELULAR INDONESIA)
        $this->actingAs($admin)
            ->get(route('bap-numbers.index', ['business_entity' => $multiFilter]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BapNumbers/Index')
                ->where('filters.business_entity', $multiFilter)
                ->has('items', 2)
                ->where('items.0.id', $bapAutoEv->id)
                ->where('items.1.id', $bapCs->id)
            );

        // Excel sequence export respects multi-entity filter too
        $res = $this->actingAs($admin)
            ->get(route('bap-numbers.export-excel', ['business_entity' => $multiFilter, 'type' => 'sequence']))
            ->assertOk();

        $spreadsheet = IOFactory::load($res->getFile()->getPathname());
        $text = collect($spreadsheet->getActiveSheet()->toArray(null, true, true, false))
            ->flatten()
            ->filter(fn ($v) => $v !== null && $v !== '')
            ->implode("\n");

        $this->assertStringContainsString('601/INTERNAL AUDIT/CS/XII/2026', $text);
        $this->assertStringContainsString('602/INTERNAL AUDIT/EV/XII/2026', $text);
        $this->assertStringNotContainsString('603/INTERNAL AUDIT/MSI/XII/2026', $text);
        $this->assertStringContainsString('Badan Usaha: CV. COMPLETE SELULAR, AUTOEV', $text);
    }

    public function test_admin_and_coordinator_can_edit_bap_number_and_sync_to_audit(): void
    {
        $admin = $this->member('admin');
        $coordinator = $this->member('coordinator');
        $auditor = $this->member('auditor');
        $category = AuditCategory::create(['name' => 'Audit Operational Retail', 'code' => 'AOR', 'is_active' => true]);
        $store = Store::create([
            'code'            => 'CS-FIX',
            'name'            => 'CS SINDANG',
            'business_entity' => 'CV. COMPLETE SELULAR',
        ]);

        $audit = Audit::create([
            'audit_number' => '390/INTERNAL AUDIT/CS/XI/2026',
            'category_id'  => $category->id,
            'audit_date'   => '2026-12-02',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
        ]);

        $bapNumber = BapNumber::create([
            'bap_date'                => '2026-12-02',
            'business_entities'       => ['CV. COMPLETE SELULAR'],
            'primary_business_entity' => 'CV. COMPLETE SELULAR',
            'bank_burden_entity'      => 'CV. COMPLETE SELULAR',
            'salary_burden_entity'    => 'CV. COMPLETE SELULAR',
            'bap_number'              => 390,
            'formatted_bap_number'    => '390/INTERNAL AUDIT/CS/XI/2026',
            'pic'                     => $auditor->name,
            'location_name'           => 'CS SINDANG',
            'purpose'                 => 'SO Rutin',
            'nominal'                 => 37000,
            'status'                  => BapNumber::STATUS_PENDING,
            'created_by'              => $admin->id,
        ]);

        // Auditor/staff cannot quick-edit BAP number
        $this->actingAs($auditor)
            ->patch(route('bap-numbers.update-number', $bapNumber), [
                'bap_number'           => 340,
                'formatted_bap_number' => '340/INTERNAL AUDIT/CS/XII/2026',
            ])
            ->assertForbidden();

        // Coordinator CAN quick-edit BAP number & it syncs to linked Audit
        $this->actingAs($coordinator)
            ->patch(route('bap-numbers.update-number', $bapNumber), [
                'bap_number'           => 340,
                'formatted_bap_number' => '340/INTERNAL AUDIT/CS/XII/2026',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $bapNumber->refresh();
        $audit->refresh();
        $this->assertSame(340, (int) $bapNumber->bap_number);
        $this->assertSame('340/INTERNAL AUDIT/CS/XII/2026', $bapNumber->formatted_bap_number);
        $this->assertSame('340/INTERNAL AUDIT/CS/XII/2026', $audit->audit_number);

        // Admin CAN also quick-edit BAP number
        $this->actingAs($admin)
            ->patch(route('bap-numbers.update-number', $bapNumber), [
                'bap_number'           => 341,
                'formatted_bap_number' => '341/INTERNAL AUDIT/CS/XII/2026',
            ])
            ->assertRedirect();

        $this->assertSame('341/INTERNAL AUDIT/CS/XII/2026', $bapNumber->fresh()->formatted_bap_number);
        $this->assertSame('341/INTERNAL AUDIT/CS/XII/2026', $audit->fresh()->audit_number);
    }

    public function test_admin_can_add_revision_note_with_screenshot_image_and_notify_coordinator(): void
    {
        Storage::fake('public');
        config([
            'filesystems.default'   => 'local',
            'services.waghub.token' => 'test-token',
            'services.waghub.url'   => 'https://waghub.test',
        ]);
        Http::fake([
            'https://waghub.test/*' => Http::response(['ok' => true], 200),
        ]);

        $admin = $this->member('admin');
        $auditor = $this->member('auditor');
        $coordinator = $this->member('coordinator');
        $coordinator->update([
            'name'  => 'Ahmad Ramdhani',
            'phone' => '6281112223334',
        ]);

        $bapNumber = BapNumber::create([
            'bap_date'                => '2026-12-02',
            'business_entities'       => ['CV. COMPLETE SELULAR'],
            'primary_business_entity' => 'CV. COMPLETE SELULAR',
            'bank_burden_entity'      => 'CV. COMPLETE SELULAR',
            'salary_burden_entity'    => 'CV. COMPLETE SELULAR',
            'bap_number'              => 390,
            'formatted_bap_number'    => '390/INTERNAL AUDIT/CS/XI/2026',
            'pic'                     => $auditor->name,
            'location_name'           => 'CS SINDANG',
            'purpose'                 => 'SO Rutin',
            'nominal'                 => 37000,
            'status'                  => BapNumber::STATUS_PENDING,
            'created_by'              => $admin->id,
        ]);

        // Non-admin cannot post revision note
        $this->actingAs($auditor)
            ->post(route('bap-numbers.revision-notes.store', $bapNumber), [
                'note' => 'Staff tidak boleh',
            ])
            ->assertForbidden();

        // Admin uploads screenshot + revision note + tags Coordinator
        $this->actingAs($admin)
            ->post(route('bap-numbers.revision-notes.store', $bapNumber), [
                'coordinator_id' => $coordinator->id,
                'note'           => 'Nomor di PDF tertulis 340, harusnya 390.',
                'send_whatsapp'  => true,
                'attachment'     => UploadedFile::fake()->image('lingkaran-bap.png', 640, 480),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $note = BapRevisionNote::where('bap_number_id', $bapNumber->id)->firstOrFail();
        $this->assertSame($coordinator->id, $note->coordinator_id);
        $this->assertNotNull($note->attachment_path);
        $this->assertTrue($note->isImageAttachment());
        $this->assertTrue($note->wa_sent);
        Storage::disk('public')->assertExists($note->attachment_path);

        // Both coordinator and auditor receive in-app notification
        $this->assertSame(1, $coordinator->notifications()->count());
        $this->assertSame(1, $auditor->notifications()->count());

        // Attachment endpoint serves the uploaded screenshot cleanly
        $this->actingAs($coordinator)
            ->get(route('bap-numbers.revision-notes.attachment', $note))
            ->assertOk();

        // Index payload exposes revision_notes with attachment_url & is_image
        $this->actingAs($coordinator)
            ->get(route('bap-numbers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('items.0.open_revision_count', 1)
                ->where('items.0.revision_notes.0.is_image', true)
                ->where('items.0.revision_notes.0.attachment_name', 'lingkaran-bap.png')
            );

        // Resolve & delete note
        $this->actingAs($admin)
            ->patch(route('bap-numbers.revision-notes.resolve', $note))
            ->assertRedirect();
        $this->assertNotNull($note->fresh()->resolved_at);

        $savedPath = $note->attachment_path;
        $this->actingAs($admin)
            ->delete(route('bap-numbers.revision-notes.destroy', $note))
            ->assertRedirect();
        $this->assertDatabaseMissing('bap_revision_notes', ['id' => $note->id]);
        Storage::disk('public')->assertMissing($savedPath);
    }

    public function test_admin_and_coordinator_can_save_annotated_paraf_pdf_and_sync_number(): void
    {
        Storage::fake('public');

        $admin = $this->member('admin');
        $coordinator = $this->member('coordinator');
        $auditor = $this->member('auditor');

        $store = Store::create([
            'code'            => 'CS-SIN-3',
            'name'            => 'CS SINDANG',
            'business_entity' => 'CV. COMPLETE SELULAR',
            'is_active'       => true,
        ]);

        $audit = Audit::create([
            'audit_number' => '340/INTERNAL AUDIT/CS/XII/2026',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
            'audit_date'   => '2026-12-02',
            'status'       => 'IN_PROGRESS',
        ]);

        $bapNumber = BapNumber::create([
            'bap_date'                => '2026-12-02',
            'business_entities'       => ['CV. COMPLETE SELULAR'],
            'primary_business_entity' => 'CV. COMPLETE SELULAR',
            'bank_burden_entity'      => 'CV. COMPLETE SELULAR',
            'salary_burden_entity'    => 'CV. COMPLETE SELULAR',
            'bap_number'              => 340,
            'formatted_bap_number'    => '340/INTERNAL AUDIT/CS/XII/2026',
            'pic'                     => $auditor->name,
            'location_name'           => 'CS SINDANG',
            'purpose'                 => 'SO Rutin',
            'nominal'                 => 37000,
            'status'                  => BapNumber::STATUS_PENDING,
            'created_by'              => $admin->id,
        ]);

        // Auditor/staff cannot upload annotated PDF
        $this->actingAs($auditor)
            ->post(route('bap-numbers.annotated-pdf', $bapNumber), [
                'annotated_pdf' => UploadedFile::fake()->create('bap-paraf.pdf', 120, 'application/pdf'),
            ])
            ->assertForbidden();

        // Admin saves annotated PDF with simultaneous BAP number update & note
        $this->actingAs($admin)
            ->post(route('bap-numbers.annotated-pdf', $bapNumber), [
                'annotated_pdf'        => UploadedFile::fake()->create('340_paraf.pdf', 150, 'application/pdf'),
                'bap_number'           => 390,
                'formatted_bap_number' => '390/INTERNAL AUDIT/CS/XII/2026',
                'note'                 => 'Nomor 340 dicoret jadi 390 dan sudah diparaf.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $bapNumber->refresh();
        $audit->refresh();

        $this->assertNotNull($bapNumber->attachment_path);
        $this->assertStringEndsWith('_paraf.pdf', (string) $bapNumber->attachment_name);
        Storage::disk('public')->assertExists($bapNumber->attachment_path);
        $this->assertSame(390, (int) $bapNumber->bap_number);
        $this->assertSame('390/INTERNAL AUDIT/CS/XII/2026', $bapNumber->formatted_bap_number);
        $this->assertSame('390/INTERNAL AUDIT/CS/XII/2026', $audit->audit_number);

        // Audit trail revision note recorded as resolved
        $log = BapRevisionNote::where('bap_number_id', $bapNumber->id)->latest('id')->firstOrFail();
        $this->assertNotNull($log->resolved_at);
        $this->assertStringContainsString('dicoret & diparaf', $log->note);
        $this->assertStringContainsString('390/INTERNAL AUDIT/CS/XII/2026', $log->note);

        // Stream preview works cleanly for Coordinator and exposes preview_stream_url
        $this->actingAs($coordinator)
            ->get(route('bap-numbers.preview', ['bapNumber' => $bapNumber->id, 'stream' => 1]))
            ->assertOk();

        // Coordinator can also save a new annotated PDF cleanly
        $prevPath = $bapNumber->attachment_path;
        $this->actingAs($coordinator)
            ->post(route('bap-numbers.annotated-pdf', $bapNumber), [
                'annotated_pdf' => UploadedFile::fake()->create('390_paraf_coord.pdf', 160, 'application/pdf'),
            ])
            ->assertRedirect();

        $bapNumber->refresh();
        $this->assertNotSame($prevPath, $bapNumber->attachment_path);
        Storage::disk('public')->assertExists($bapNumber->attachment_path);
        Storage::disk('public')->assertMissing($prevPath);
    }

    public function test_soft_deleting_audit_releases_audit_number_for_reuse(): void
    {
        $coordinator = $this->member('coordinator');
        $auditor = $this->member('auditor');

        $store = Store::create([
            'code'            => 'CS-TUP',
            'name'            => 'CS TUPAREV',
            'business_entity' => 'CV. COMPLETE SELULAR',
            'is_active'       => true,
        ]);

        $audit = Audit::create([
            'audit_number' => '406/INTERNAL AUDIT/CS/XII/2026',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
            'audit_date'   => '2026-12-18',
            'status'       => 'IN_PROGRESS',
        ]);

        // Deleting audit appends -DEL-{id} so the number can be reused immediately
        $audit->delete();
        $this->assertSoftDeleted('audits', ['id' => $audit->id]);
        $this->assertStringEndsWith('-DEL-' . $audit->id, (string) $audit->fresh()->audit_number);

        $this->actingAs($coordinator)
            ->post(route('coordinator.audits.store'), [
                'audit_number' => '406/INTERNAL AUDIT/CS/XII/2026',
                'title'        => 'NBH CASH BACK TTVP',
                'store_id'     => $store->id,
                'auditor_ids'  => [$auditor->id],
                'audit_date'   => '2026-12-19',
                'status'       => 'IN_PROGRESS',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('audits', [
            'audit_number' => '406/INTERNAL AUDIT/CS/XII/2026',
            'title'        => 'NBH CASH BACK TTVP',
            'deleted_at'   => null,
        ]);
    }

    public function test_only_admin_can_quick_upload_bap_file_and_sync_to_linked_audit(): void
    {
        Storage::fake('public');

        $admin = $this->member('admin');
        $coordinator = $this->member('coordinator');
        $auditor = $this->member('auditor');

        $store = Store::create([
            'code'            => 'ONL-CRB',
            'name'            => 'DEPO CIREBON',
            'business_entity' => 'ONLINE',
            'is_active'       => true,
        ]);

        $audit = Audit::create([
            'audit_number' => '025/INTERNAL AUDIT/ONL/XI/2026',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
            'audit_date'   => '2026-11-12',
            'status'       => 'IN_PROGRESS',
        ]);

        $bapNumber = BapNumber::create([
            'bap_date'                => '2026-11-12',
            'business_entities'       => ['ONLINE'],
            'primary_business_entity' => 'ONLINE',
            'bank_burden_entity'      => 'ONLINE',
            'salary_burden_entity'    => 'ONLINE',
            'bap_number'              => 25,
            'formatted_bap_number'    => '025/INTERNAL AUDIT/ONL/XI/2026',
            'pic'                     => $auditor->name,
            'location_name'           => 'DEPO CIREBON',
            'purpose'                 => 'SO Rutin',
            'nominal'                 => 0,
            'status'                  => BapNumber::STATUS_PENDING,
            'created_by'              => $admin->id,
        ]);

        // Coordinator & Auditor are forbidden (Admin only)
        $this->actingAs($coordinator)
            ->post(route('bap-numbers.upload-bap', $bapNumber), [
                'bap_file' => UploadedFile::fake()->create('bap-025.pdf', 100, 'application/pdf'),
            ])
            ->assertForbidden();

        $this->actingAs($auditor)
            ->post(route('bap-numbers.upload-bap', $bapNumber), [
                'bap_file' => UploadedFile::fake()->create('bap-025.pdf', 100, 'application/pdf'),
            ])
            ->assertForbidden();

        // Admin uploads BAP file directly -> saved on BapNumber and synced to linked AuditDocument without duplicating
        $this->actingAs($admin)
            ->post(route('bap-numbers.upload-bap', $bapNumber), [
                'bap_file' => UploadedFile::fake()->create('025_BAP_DEPO_CIREBON.pdf', 150, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $bapNumber->refresh();
        $this->assertNotNull($bapNumber->attachment_path);
        $this->assertSame('025_BAP_DEPO_CIREBON.pdf', $bapNumber->attachment_name);
        $this->assertNotNull($bapNumber->audit_document_id);
        Storage::disk('public')->assertExists($bapNumber->attachment_path);

        $this->assertDatabaseHas('audit_documents', [
            'id'            => $bapNumber->audit_document_id,
            'audit_id'      => $audit->id,
            'document_type' => 'BAP',
            'file_name'     => '025_BAP_DEPO_CIREBON.pdf',
        ]);

        // Visiting index afterwards does not create any duplicate BapNumber row
        $this->actingAs($admin)->get(route('bap-numbers.index'))->assertOk();
        $this->assertSame(1, BapNumber::where('formatted_bap_number', '025/INTERNAL AUDIT/ONL/XI/2026')->count());
    }

    public function test_period_summary_includes_per_entity_nbh_nbl_and_write_off_breakdown(): void
    {
        $admin = $this->member('admin');

        $csBap = BapNumber::create([
            'bap_date'                => '2026-12-10',
            'business_entities'       => ['CV. COMPLETE SELULAR'],
            'primary_business_entity' => 'CV. COMPLETE SELULAR',
            'bank_burden_entity'      => 'CV. COMPLETE SELULAR',
            'salary_burden_entity'    => 'CV. COMPLETE SELULAR',
            'bap_number'              => 301,
            'formatted_bap_number'    => '301/INTERNAL AUDIT/CS/XII/2026',
            'pic'                     => 'Radit',
            'purpose'                 => 'SO Toko CS',
            'so_result_types'         => ['NBH', 'NBL', 'WRITE OFF'],
            'nominal'                 => 150000,
            'nbh_additional_amount'   => 25000,
            'nbl_amount'              => 40000,
            'write_off_note'          => 'Rp 15.000',
            'status'                  => BapNumber::STATUS_SELESAI,
            'period_label'            => 'DESEMBER',
        ]);
        $csBap->nbhItems()->create([
            'employee_name'        => 'Budi',
            'amount'               => 175000,
            'salary_burden_entity' => 'CV. COMPLETE SELULAR',
            'sort_order'           => 0,
        ]);

        BapNumber::create([
            'bap_date'                => '2026-12-12',
            'business_entities'       => ['PT. SATU MEDIA INDONESIA'],
            'primary_business_entity' => 'PT. SATU MEDIA INDONESIA',
            'bank_burden_entity'      => 'PT. SATU MEDIA INDONESIA',
            'salary_burden_entity'    => 'PT. SATU MEDIA INDONESIA',
            'bap_number'              => 45,
            'formatted_bap_number'    => '045/INTERNAL AUDIT/SMI/XII/2026',
            'pic'                     => 'Arief',
            'purpose'                 => 'SO Gudang SMI',
            'so_result_types'         => ['WRITE OFF'],
            'nominal'                 => 0,
            'nbl_amount'              => 10000,
            'write_off_note'          => 'WO barang rusak 2 pcs',
            'status'                  => BapNumber::STATUS_PENDING,
            'period_label'            => 'DESEMBER',
        ]);

        // Out-of-range record must be excluded
        BapNumber::create([
            'bap_date'                => '2026-10-01',
            'business_entities'       => ['CV. COMPLETE SELULAR'],
            'primary_business_entity' => 'CV. COMPLETE SELULAR',
            'bank_burden_entity'      => 'CV. COMPLETE SELULAR',
            'salary_burden_entity'    => 'CV. COMPLETE SELULAR',
            'bap_number'              => 200,
            'formatted_bap_number'    => '200/INTERNAL AUDIT/CS/X/2026',
            'pic'                     => 'Radit',
            'purpose'                 => 'SO Oktober',
            'so_result_types'         => ['NBH'],
            'nominal'                 => 999999,
            'status'                  => BapNumber::STATUS_SELESAI,
            'period_label'            => 'OKTOBER',
        ]);

        $this->actingAs($admin)
            ->get(route('bap-numbers.index', [
                'date_range' => 'custom',
                'date_from'  => '2026-12-01',
                'date_to'    => '2026-12-31',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BapNumbers/Index')
                ->where('summary.total', 2)
                ->where('summary.total_nbh', 175000)
                ->where('summary.total_nbh_allocation', 175000)
                ->where('summary.total_nbl', 50000)
                ->where('summary.total_write_off_amount', 15000)
                ->where('summary.total_write_off_count', 2)
                ->has('summary.entity_breakdown', 2)
                ->where('summary.entity_breakdown.0.entity', 'CV. COMPLETE SELULAR')
                ->where('summary.entity_breakdown.0.nbh_total', 175000)
                ->where('summary.entity_breakdown.0.nbl_total', 40000)
                ->where('summary.entity_breakdown.0.write_off_amount', 15000)
                ->where('summary.entity_breakdown.0.write_off_count', 1)
                ->where('summary.entity_breakdown.1.entity', 'PT. SATU MEDIA INDONESIA')
                ->where('summary.entity_breakdown.1.nbl_total', 10000)
                ->where('summary.entity_breakdown.1.write_off_amount', 0)
                ->where('summary.entity_breakdown.1.write_off_count', 1)
            );
    }

    public function test_coordinator_can_update_bap_business_entity_and_number_inline(): void
    {
        $coordinator = $this->member('coordinator');
        $auditor = $this->member('auditor');

        $bapNumber = BapNumber::create([
            'bap_date'                => '2026-12-23',
            'business_entities'       => ['PT. MEDIA SELULAR INDONESIA'],
            'primary_business_entity' => 'PT. MEDIA SELULAR INDONESIA',
            'bank_burden_entity'      => 'PT. MEDIA SELULAR INDONESIA',
            'salary_burden_entity'    => 'PT. MEDIA SELULAR INDONESIA',
            'bap_number'              => 424,
            'formatted_bap_number'    => '424/INTERNAL AUDIT/MSI/XII/2026',
            'pic'                     => 'ARI YUDHA',
            'location_name'           => 'DEPO PALEMBANG',
            'purpose'                 => 'MT 066 BAP PALEMBANG',
            'so_result_types'         => ['NBH'],
            'nominal'                 => 0,
            'status'                  => BapNumber::STATUS_PENDING,
            'period_label'            => 'DESEMBER',
        ]);

        // Auditor must be forbidden
        $this->actingAs($auditor)
            ->patch(route('bap-numbers.update-number', $bapNumber), [
                'bap_number'           => 66,
                'formatted_bap_number' => '066/INTERNAL AUDIT/MT/XII/2026',
                'business_entity'      => 'MAJU TECNOLOGI',
            ])
            ->assertForbidden();

        // Coordinator updates No. BAP and Business Entity together
        $this->actingAs($coordinator)
            ->patch(route('bap-numbers.update-number', $bapNumber), [
                'bap_number'           => 66,
                'formatted_bap_number' => '066/INTERNAL AUDIT/MT/XII/2026',
                'business_entity'      => 'MAJU TECNOLOGI',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $bapNumber->refresh();
        $this->assertSame(66, (int) $bapNumber->bap_number);
        $this->assertSame('066/INTERNAL AUDIT/MT/XII/2026', $bapNumber->formatted_bap_number);
        $this->assertSame('MAJU TECNOLOGI', $bapNumber->primary_business_entity);
        $this->assertSame(['MAJU TECNOLOGI'], $bapNumber->business_entities);
        $this->assertSame('MAJU TECNOLOGI', $bapNumber->bank_burden_entity);
        $this->assertSame('MAJU TECNOLOGI', $bapNumber->salary_burden_entity);
    }

    public function test_auto_detection_recognizes_mt_and_online_bap_documents_even_under_different_audit_entity(): void
    {
        Storage::fake('local');
        config(['filesystems.default' => 'local']);

        BusinessEntity::firstOrCreate(['name' => 'MAJU TECNOLOGI'], ['legal_name' => 'CV. MAJU TECNOLOGI', 'letter_code' => 'MT', 'is_active' => true]);
        BusinessEntity::firstOrCreate(['name' => 'ONLINE'], ['legal_name' => 'ONLINE', 'letter_code' => 'ONL', 'is_active' => true]);
        BusinessEntity::firstOrCreate(['name' => 'PT. MEDIA SELULAR INDONESIA'], ['legal_name' => 'PT. MEDIA SELULAR INDONESIA', 'letter_code' => 'MSI', 'is_active' => true]);

        $auditor = $this->member('auditor');
        $category = AuditCategory::create(['name' => 'Audit Distribusi & Online', 'code' => 'DIST', 'is_active' => true]);
        $store = Store::create([
            'code'            => 'GMPLB',
            'name'            => 'DEPO PALEMBANG',
            'business_entity' => 'PT. MEDIA SELULAR INDONESIA',
        ]);
        $audit = Audit::create([
            'audit_number' => '424/INTERNAL AUDIT/MSI/XII/2026',
            'category_id'  => $category->id,
            'audit_date'   => '2026-12-23',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
        ]);

        // Upload MT 066 document under MSI-numbered Depo Palembang audit
        $this->actingAs($auditor)
            ->post(route('auditor.audits.documents.store', $audit), [
                'document_type' => 'BAP',
                'title'         => 'MT 066 BAP PALEMBANG 23-12-2026',
                'file'          => UploadedFile::fake()->create('MT 066 BAP PALEMBANG 23-12-2026.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $mtDoc = AuditDocument::where('file_name', 'MT 066 BAP PALEMBANG 23-12-2026.pdf')->firstOrFail();
        $mtBap = BapNumber::where('audit_document_id', $mtDoc->id)->firstOrFail();

        $this->assertSame('MAJU TECNOLOGI', $mtBap->primary_business_entity);
        $this->assertSame('MAJU TECNOLOGI', $mtBap->bank_burden_entity);
        $this->assertSame(66, (int) $mtBap->bap_number);
        $this->assertSame('066/INTERNAL AUDIT/MT/XII/2026', $mtBap->formatted_bap_number);

        // Upload ONL 027 document
        $this->actingAs($auditor)
            ->post(route('auditor.audits.documents.store', $audit), [
                'document_type' => 'BAP',
                'title'         => 'ONL 027 BAP PALEMBANG 23-12-2026',
                'file'          => UploadedFile::fake()->create('ONL 027 BAP PALEMBANG 23-12-2026.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $onlDoc = AuditDocument::where('file_name', 'ONL 027 BAP PALEMBANG 23-12-2026.pdf')->firstOrFail();
        $onlBap = BapNumber::where('audit_document_id', $onlDoc->id)->firstOrFail();

        $this->assertSame('ONLINE', $onlBap->primary_business_entity);
        $this->assertSame('ONLINE', $onlBap->bank_burden_entity);
        $this->assertSame(27, (int) $onlBap->bap_number);
        $this->assertSame('027/INTERNAL AUDIT/ONL/XII/2026', $onlBap->formatted_bap_number);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }
}
