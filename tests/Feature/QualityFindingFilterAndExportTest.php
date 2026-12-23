<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\Finding;
use App\Models\QualityFinding;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class QualityFindingFilterAndExportTest extends TestCase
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

    public function test_index_filters_by_month_year_category_and_search_and_exports_matching_excel(): void
    {
        $coordinator = $this->member('coordinator');
        $auditor = $this->member('auditor');
        $category = AuditCategory::create(['name' => 'Audit Operational Retail', 'code' => 'OPS', 'is_active' => true]);

        $storeA = Store::create([
            'code'            => 'COMPWK',
            'name'            => 'CSN PURWAKARTA',
            'business_entity' => 'PT COMPLETE SOLUSI NUSANTARA',
        ]);
        $storeB = Store::create([
            'code'            => 'TTVP',
            'name'            => 'CS TUPAREV',
            'business_entity' => 'CV. COMPLETE SELULAR',
        ]);

        $auditDec = Audit::create([
            'audit_number' => '038/INTERNAL AUDIT/CSN/XII/2026',
            'category_id'  => $category->id,
            'audit_date'   => '2026-12-17',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $storeA->id,
            'auditor_id'   => $auditor->id,
        ]);

        $auditNov = Audit::create([
            'audit_number' => '021/INTERNAL AUDIT/CS/XI/2026',
            'category_id'  => $category->id,
            'audit_date'   => '2026-11-10',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $storeB->id,
            'auditor_id'   => $auditor->id,
        ]);

        $findingDec = Finding::create([
            'audit_id'       => $auditDec->id,
            'category_id'    => $category->id,
            'finding'        => 'Ditemukan mark up nota pembelian alat rumah tangga',
            'recommendation' => 'Evaluasi kontrol pembelian dan wewenang',
            'loss_amount'    => 293000,
            'severity'       => Finding::SEVERITY_MEDIUM,
            'status'         => Finding::STATUS_OPEN,
        ]);

        $findingNov = Finding::create([
            'audit_id'       => $auditNov->id,
            'category_id'    => $category->id,
            'finding'        => 'Selisih kas besar toko tuparev',
            'recommendation' => 'Audit menyeluruh kas harian',
            'loss_amount'    => 55000000,
            'severity'       => Finding::SEVERITY_MAJOR,
            'status'         => Finding::STATUS_OPEN,
        ]);

        $qfDec = QualityFinding::create([
            'finding_id'       => $findingDec->id,
            'audit_id'         => $auditDec->id,
            'quality_category' => [QualityFinding::CATEGORY_FRAUD_RISK, QualityFinding::CATEGORY_SYSTEM_CONTROL],
            'title'            => 'Temuan Kritis: Mark up nota alat rumah tangga',
            'impact_amount'    => 293000,
            'root_cause'       => 'Tidak adanya kontrol wewenang pembelian',
            'systemic_issue'   => 'Celah SOP pembelian operasional',
            'recommendation'   => 'Terapkan verifikasi 2 lapis untuk nota belanja',
            'reported_by'      => $auditor->id,
            'status'           => 'REPORTED',
        ]);
        $qfDec->timestamps = false;
        $qfDec->created_at = '2026-12-17 16:09:00';
        $qfDec->save();

        $qfNov = QualityFinding::create([
            'finding_id'       => $findingNov->id,
            'audit_id'         => $auditNov->id,
            'quality_category' => [QualityFinding::CATEGORY_IMPACT_50M],
            'title'            => 'Temuan Kritis: Selisih kas besar Tuparev',
            'impact_amount'    => 55000000,
            'root_cause'       => 'Rekonsiliasi harian tidak berjalan',
            'recommendation'   => 'Wajib setor harian dengan verifikasi',
            'reported_by'      => $auditor->id,
            'status'           => 'REPORTED',
        ]);
        $qfNov->timestamps = false;
        $qfNov->created_at = '2026-11-10 10:00:00';
        $qfNov->save();

        // Filter by December 2026 -> only qfDec returned and stats reflect December 2026
        $this->actingAs($coordinator)
            ->get(route('coordinator.finding-qualities.index', [
                'month' => '12',
                'year'  => '2026',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auditor/FindingQualities/Index')
                ->has('qualityFindings', 1)
                ->where('qualityFindings.0.id', $qfDec->id)
                ->where('stats.total', 1)
                ->where('stats.fraud_risk', 1)
                ->where('stats.impact_50m', 0)
                ->where('filters.month', '12')
                ->where('filters.year', '2026')
            );

        // Search by store/title across all periods
        $this->actingAs($coordinator)
            ->get(route('coordinator.finding-qualities.index', [
                'search' => 'Tuparev',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('qualityFindings', 1)
                ->where('qualityFindings.0.id', $qfNov->id)
            );

        // Export Excel filtered by December 2026
        $response = $this->actingAs($coordinator)
            ->get(route('coordinator.finding-qualities.export-excel', [
                'month' => '12',
                'year'  => '2026',
            ]));

        $response->assertOk();
        $this->assertStringContainsString('Laporan_Finding_Quality_DESEMBER_2026', (string) $response->headers->get('content-disposition'));

        ob_start();
        $response->sendContent();
        $binary = ob_get_clean();
        $tmpPath = tempnam(sys_get_temp_dir(), 'qf_xlsx_');
        file_put_contents($tmpPath, $binary);

        try {
            $spreadsheet = IOFactory::load($tmpPath);
            $sheet = $spreadsheet->getSheetByName('FINDING QUALITY');
            $this->assertNotNull($sheet);
            $this->assertStringContainsString('Periode: Desember 2026', (string) $sheet->getCell('A2')->getValue());
            $this->assertSame('NO', $sheet->getCell('A5')->getValue());
            $this->assertSame('KATEGORI FINDING QUALITY', $sheet->getCell('G5')->getValue());
            $this->assertSame('038/INTERNAL AUDIT/CSN/XII/2026', $sheet->getCell('C6')->getValue());
            $this->assertSame('CSN PURWAKARTA', $sheet->getCell('E6')->getValue());
            $this->assertEquals(293000, (float) $sheet->getCell('L6')->getValue());
            $this->assertSame('TOTAL (1 TEMUAN)', $sheet->getCell('A7')->getValue());
            $this->assertSame('=SUM(L6:L6)', $sheet->getCell('L7')->getValue());
        } finally {
            @unlink($tmpPath);
        }

        // Auditor route also works and scopes strictly to auditor's own audits
        $otherAuditor = $this->member('auditor');
        $auditorExport = $this->actingAs($otherAuditor)
            ->get(route('auditor.finding-qualities.export-excel', ['year' => '2026']));
        $auditorExport->assertOk();

        ob_start();
        $auditorExport->sendContent();
        $otherBinary = ob_get_clean();
        $tmpOther = tempnam(sys_get_temp_dir(), 'qf_other_');
        file_put_contents($tmpOther, $otherBinary);

        try {
            $otherSheet = IOFactory::load($tmpOther)->getSheetByName('FINDING QUALITY');
            $this->assertStringContainsString('Tidak ada data Finding Quality', (string) $otherSheet->getCell('A6')->getValue());
        } finally {
            @unlink($tmpOther);
        }
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }
}
