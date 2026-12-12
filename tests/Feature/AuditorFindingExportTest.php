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

class AuditorFindingExportTest extends TestCase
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

    public function test_auditor_can_download_findings_excel_scoped_to_visible_category(): void
    {
        $finance = AuditCategory::create(['name' => 'Audit Finance', 'is_active' => true]);
        $distribusi = AuditCategory::create(['name' => 'Audit Distribusi & Online', 'is_active' => true]);

        $staff = User::factory()->create(['is_active' => true, 'audit_category_id' => $finance->id]);
        $staff->assignRole(Role::findOrCreate('auditor', 'web'));
        $staff->auditCategories()->sync([$finance->id]);

        $otherStaff = User::factory()->create(['is_active' => true, 'audit_category_id' => $distribusi->id]);
        $otherStaff->assignRole(Role::findOrCreate('auditor', 'web'));
        $otherStaff->auditCategories()->sync([$distribusi->id]);

        $storeA = Store::create(['code' => 'FIN1', 'name' => 'TOKO FINANCE A', 'type' => 'toko', 'status' => 'active']);
        $storeB = Store::create(['code' => 'DIS1', 'name' => 'GUDANG DIST B', 'type' => 'gudang', 'status' => 'active']);

        $financeAudit = Audit::create([
            'audit_number' => 'AUD-FIN-001',
            'category_id'  => $finance->id,
            'store_id'     => $storeA->id,
            'auditor_id'   => $staff->id,
            'audit_date'   => '2026-12-10',
            'status'       => 'IN_PROGRESS',
        ]);

        $distAudit = Audit::create([
            'audit_number' => 'AUD-DIS-001',
            'category_id'  => $distribusi->id,
            'store_id'     => $storeB->id,
            'auditor_id'   => $otherStaff->id,
            'audit_date'   => '2026-12-10',
            'status'       => 'IN_PROGRESS',
        ]);

        Finding::create([
            'audit_id'       => $financeAudit->id,
            'category_id'    => $finance->id,
            'finding'        => 'Selisih kas kecil toko finance',
            'recommendation' => 'Lakukan opname harian',
            'severity'       => Finding::SEVERITY_MINOR,
            'status'         => Finding::STATUS_OPEN,
        ]);

        Finding::create([
            'audit_id'       => $distAudit->id,
            'category_id'    => $distribusi->id,
            'finding'        => 'Selisih stok gudang distribusi',
            'recommendation' => 'Cek kartu stok',
            'severity'       => Finding::SEVERITY_MAJOR,
            'status'         => Finding::STATUS_OPEN,
        ]);

        $response = $this->actingAs($staff)
            ->get(route('auditor.findings.export', ['period' => '2026-12']));

        $response->assertOk();

        $spreadsheet = IOFactory::load($response->getFile()->getPathname());
        $sheetText = '';
        foreach ($spreadsheet->getActiveSheet()->toArray() as $row) {
            $sheetText .= ' ' . implode(' ', array_map(fn ($v) => (string) $v, $row));
        }

        $this->assertStringContainsString('Selisih kas kecil toko finance', $sheetText);
        $this->assertStringNotContainsString('Selisih stok gudang distribusi', $sheetText);
    }
}
