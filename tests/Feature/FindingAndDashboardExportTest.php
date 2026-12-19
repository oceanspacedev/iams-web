<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\Finding;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FindingAndDashboardExportTest extends TestCase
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

    public function test_dashboard_excel_export_succeeds_and_filters_by_status(): void
    {
        [$admin, $openFinding, $progressFinding, $closedFinding] = $this->seedMixedFindings();

        // 1. Dashboard export with status=OPEN succeeds (no undefined variable crash) & only exports OPEN
        $openRes = $this->actingAs($admin)
            ->get(route('admin.dashboard.export', ['status' => 'OPEN']))
            ->assertOk();

        $openText = $this->readXlsxText($openRes->getFile()->getPathname(), 'DATA TEMUAN');
        $this->assertStringContainsString('TEMUAN_STATUS_OPEN_UNIK', $openText);
        $this->assertStringNotContainsString('TEMUAN_STATUS_PROGRESS_UNIK', $openText);
        $this->assertStringNotContainsString('TEMUAN_STATUS_CLOSED_UNIK', $openText);

        // 2. Dashboard export with status=PROGRESS only exports progress statuses
        $progRes = $this->actingAs($admin)
            ->get(route('admin.dashboard.export', ['status' => 'PROGRESS']))
            ->assertOk();

        $progText = $this->readXlsxText($progRes->getFile()->getPathname(), 'DATA TEMUAN');
        $this->assertStringContainsString('TEMUAN_STATUS_PROGRESS_UNIK', $progText);
        $this->assertStringNotContainsString('TEMUAN_STATUS_OPEN_UNIK', $progText);
        $this->assertStringNotContainsString('TEMUAN_STATUS_CLOSED_UNIK', $progText);

        // 3. Dashboard export with multi-status OPEN,PROGRESS exports OPEN + PROGRESS only (excludes CLOSED)
        $multiRes = $this->actingAs($admin)
            ->get(route('admin.dashboard.export', ['status' => 'OPEN,PROGRESS']))
            ->assertOk();

        $multiText = $this->readXlsxText($multiRes->getFile()->getPathname(), 'DATA TEMUAN');
        $this->assertStringContainsString('TEMUAN_STATUS_OPEN_UNIK', $multiText);
        $this->assertStringContainsString('TEMUAN_STATUS_PROGRESS_UNIK', $multiText);
        $this->assertStringContainsString('TEMUAN_STATUS_WAIT_UNIK', $multiText);
        $this->assertStringNotContainsString('TEMUAN_STATUS_CLOSED_UNIK', $multiText);
        $this->assertStringContainsString('STATUS: OPEN + ON PROGRESS', $multiText);

        // 4. Dashboard export with no status filter exports all
        $allRes = $this->actingAs($admin)
            ->get(route('admin.dashboard.export'))
            ->assertOk();

        $allText = $this->readXlsxText($allRes->getFile()->getPathname(), 'DATA TEMUAN');
        $this->assertStringContainsString('TEMUAN_STATUS_OPEN_UNIK', $allText);
        $this->assertStringContainsString('TEMUAN_STATUS_PROGRESS_UNIK', $allText);
        $this->assertStringContainsString('TEMUAN_STATUS_CLOSED_UNIK', $allText);
    }

    public function test_findings_recap_excel_export_respects_open_progress_closed_and_all_status_filters(): void
    {
        [$admin] = $this->seedMixedFindings();

        // OPEN only
        $openRes = $this->actingAs($admin)
            ->get(route('admin.findings.export', ['status' => 'OPEN']))
            ->assertOk();
        $openText = $this->readXlsxText($openRes->getFile()->getPathname());
        $this->assertStringContainsString('TEMUAN_STATUS_OPEN_UNIK', $openText);
        $this->assertStringNotContainsString('TEMUAN_STATUS_PROGRESS_UNIK', $openText);
        $this->assertStringNotContainsString('TEMUAN_STATUS_CLOSED_UNIK', $openText);
        $this->assertStringContainsString('STATUS: OPEN', $openText);

        // PROGRESS only (IN_PROGRESS + WAITING_VERIFICATION + VERIFIED)
        $progRes = $this->actingAs($admin)
            ->get(route('admin.findings.export', ['status' => 'PROGRESS']))
            ->assertOk();
        $progText = $this->readXlsxText($progRes->getFile()->getPathname());
        $this->assertStringContainsString('TEMUAN_STATUS_PROGRESS_UNIK', $progText);
        $this->assertStringContainsString('TEMUAN_STATUS_WAIT_UNIK', $progText);
        $this->assertStringNotContainsString('TEMUAN_STATUS_OPEN_UNIK', $progText);
        $this->assertStringNotContainsString('TEMUAN_STATUS_CLOSED_UNIK', $progText);

        // Multi-status OPEN,PROGRESS only (excludes CLOSED)
        $multiRes = $this->actingAs($admin)
            ->get(route('admin.findings.export', ['status' => 'OPEN,PROGRESS']))
            ->assertOk();
        $multiText = $this->readXlsxText($multiRes->getFile()->getPathname());
        $this->assertStringContainsString('TEMUAN_STATUS_OPEN_UNIK', $multiText);
        $this->assertStringContainsString('TEMUAN_STATUS_PROGRESS_UNIK', $multiText);
        $this->assertStringContainsString('TEMUAN_STATUS_WAIT_UNIK', $multiText);
        $this->assertStringNotContainsString('TEMUAN_STATUS_CLOSED_UNIK', $multiText);
        $this->assertStringContainsString('STATUS: OPEN + ON PROGRESS', $multiText);

        // ALL (no status filter)
        $allRes = $this->actingAs($admin)
            ->get(route('admin.findings.export'))
            ->assertOk();
        $allText = $this->readXlsxText($allRes->getFile()->getPathname());
        $this->assertStringContainsString('TEMUAN_STATUS_OPEN_UNIK', $allText);
        $this->assertStringContainsString('TEMUAN_STATUS_PROGRESS_UNIK', $allText);
        $this->assertStringContainsString('TEMUAN_STATUS_CLOSED_UNIK', $allText);
    }

    private function seedMixedFindings(): array
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));

        $auditor = User::factory()->create(['is_active' => true]);
        $auditor->assignRole(Role::findOrCreate('auditor', 'web'));

        $category = AuditCategory::create(['name' => 'Audit Operational Retail', 'code' => 'AOR', 'is_active' => true]);
        $store = Store::create([
            'code'            => 'CS-EXP1',
            'name'            => 'CS EXPORT SATU',
            'business_entity' => 'CV. COMPLETE SELULAR',
        ]);

        $audit = Audit::create([
            'audit_number' => '901/INTERNAL AUDIT/CS/XII/2026',
            'category_id'  => $category->id,
            'audit_date'   => '2026-12-10',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
        ]);

        $open = Finding::create([
            'audit_id'       => $audit->id,
            'category_id'    => $category->id,
            'finding'        => 'TEMUAN_STATUS_OPEN_UNIK',
            'recommendation' => 'Segera tindak lanjuti',
            'loss_amount'    => 10000,
            'severity'       => Finding::SEVERITY_MINOR,
            'status'         => Finding::STATUS_OPEN,
        ]);

        $progress = Finding::create([
            'audit_id'       => $audit->id,
            'category_id'    => $category->id,
            'finding'        => 'TEMUAN_STATUS_PROGRESS_UNIK',
            'recommendation' => 'Sedang berjalan',
            'loss_amount'    => 20000,
            'severity'       => Finding::SEVERITY_MEDIUM,
            'status'         => Finding::STATUS_IN_PROGRESS,
        ]);

        Finding::create([
            'audit_id'       => $audit->id,
            'category_id'    => $category->id,
            'finding'        => 'TEMUAN_STATUS_WAIT_UNIK',
            'recommendation' => 'Menunggu verifikasi',
            'loss_amount'    => 0,
            'severity'       => Finding::SEVERITY_MINOR,
            'status'         => Finding::STATUS_WAITING_VERIFICATION,
        ]);

        $closed = Finding::create([
            'audit_id'       => $audit->id,
            'category_id'    => $category->id,
            'finding'        => 'TEMUAN_STATUS_CLOSED_UNIK',
            'recommendation' => 'Sudah selesai',
            'loss_amount'    => 30000,
            'severity'       => Finding::SEVERITY_MAJOR,
            'status'         => Finding::STATUS_CLOSED,
        ]);

        return [$admin, $open, $progress, $closed];
    }

    public function test_admin_dashboard_and_excel_export_filter_by_custom_date_range(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));

        $category = AuditCategory::create(['name' => 'Audit Operational Retail', 'is_active' => true]);
        $store = Store::create([
            'code'            => 'CS-RNG',
            'name'            => 'CS RANGE',
            'business_entity' => 'CV. COMPLETE SELULAR',
            'is_active'       => true,
        ]);

        $auditInRange = Audit::create([
            'audit_number' => 'AUD-RNG-001',
            'store_id'     => $store->id,
            'category_id'  => $category->id,
            'auditor_id'   => $admin->id,
            'audit_date'   => '2026-12-10',
            'status'       => 'IN_PROGRESS',
        ]);
        $auditOutOfRange = Audit::create([
            'audit_number' => 'AUD-RNG-002',
            'store_id'     => $store->id,
            'category_id'  => $category->id,
            'auditor_id'   => $admin->id,
            'audit_date'   => '2026-11-15',
            'status'       => 'IN_PROGRESS',
        ]);

        Finding::create([
            'audit_id'       => $auditInRange->id,
            'category_id'    => $category->id,
            'finding'        => 'TEMUAN_DALAM_RENTANG_DES',
            'recommendation' => 'Tindak lanjut desember',
            'loss_amount'    => 15000,
            'severity'       => Finding::SEVERITY_MINOR,
            'status'         => Finding::STATUS_OPEN,
        ]);

        Finding::create([
            'audit_id'       => $auditOutOfRange->id,
            'category_id'    => $category->id,
            'finding'        => 'TEMUAN_LUAR_RENTANG_NOV',
            'recommendation' => 'Tindak lanjut november',
            'loss_amount'    => 99000,
            'severity'       => Finding::SEVERITY_MAJOR,
            'status'         => Finding::STATUS_OPEN,
        ]);

        // Dashboard Inertia payload filters strictly by date_from..date_to
        $this->actingAs($admin)
            ->get(route('admin.dashboard', [
                'date_from' => '2026-12-01',
                'date_to'   => '2026-12-19',
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.date_from', '2026-12-01')
                ->where('filters.date_to', '2026-12-19')
                ->where('stats.total_audits', 1)
                ->where('stats.total_findings', 1)
                ->where('stats.total_loss_amount', 15000)
                ->has('follow_up_findings', 1)
            );

        // Excel export respects custom date_from..date_to too
        $res = $this->actingAs($admin)
            ->get(route('admin.dashboard.export', [
                'date_from' => '2026-12-01',
                'date_to'   => '2026-12-19',
            ]))
            ->assertOk();

        $text = $this->readXlsxText($res->getFile()->getPathname(), 'DATA TEMUAN');
        $this->assertStringContainsString('TEMUAN_DALAM_RENTANG_DES', $text);
        $this->assertStringNotContainsString('TEMUAN_LUAR_RENTANG_NOV', $text);
        $this->assertStringContainsString('01-12-2026 S/D 19-12-2026', $text);
    }

    private function readXlsxText(string $path, ?string $sheetName = null): string
    {
        $spreadsheet = IOFactory::load($path);
        $sheet = $sheetName ? $spreadsheet->getSheetByName($sheetName) : $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);

        return collect($rows)
            ->flatten()
            ->filter(fn ($v) => $v !== null && $v !== '')
            ->implode("\n");
    }
}
