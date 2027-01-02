<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\Finding;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditTypeFilterTest extends TestCase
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

    public function test_admin_coordinator_and_auditor_can_search_and_filter_by_audit_type(): void
    {
        $admin = $this->member('admin');
        $coordinator = $this->member('coordinator');
        $auditor = $this->member('auditor');

        $financeCat = AuditCategory::create([
            'name'        => 'Audit Finance',
            'code'        => 'AF',
            'audit_types' => ['Audit AR', 'Audit Biaya', 'Audit Kas'],
            'is_active'   => true,
        ]);

        $store = Store::create([
            'code'            => 'CSA-MSI-840',
            'name'            => 'MSI',
            'business_entity' => 'PT. MEDIA SELULAR INDONESIA',
        ]);

        $auditAr = Audit::create([
            'audit_number' => 'LHP/013/INTERNAL AUDIT/AF/XII/2026',
            'title'        => 'Pemeriksaan Piutang PT MSI',
            'category_id'  => $financeCat->id,
            'audit_type'   => 'Audit AR',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
            'audit_date'   => '2026-12-24',
            'status'       => 'PLANNED',
        ]);

        Audit::create([
            'audit_number' => '444/INTERNAL AUDIT/AF/XII/2026',
            'title'        => 'Pemeriksaan Pengeluaran EXC',
            'category_id'  => $financeCat->id,
            'audit_type'   => 'Audit Biaya',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
            'audit_date'   => '2026-12-24',
            'status'       => 'PLANNED',
        ]);

        // Admin: search by audit_type ("Audit AR") and receive categories.audit_types
        $this->actingAs($admin)
            ->get(route('admin.audits.index', ['search' => 'Audit AR']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Audits/Index')
                ->has('audits', 1)
                ->where('audits.0.id', $auditAr->id)
                ->where('audits.0.audit_type', 'Audit AR')
                ->where('categories.0.audit_types', ['Audit AR', 'Audit Biaya', 'Audit Kas'])
            );

        // Coordinator: filter by explicit audit_type
        $this->actingAs($coordinator)
            ->get(route('coordinator.audits.index', ['audit_type' => 'Audit AR']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Coordinator/Audits/Index')
                ->has('audits', 1)
                ->where('audits.0.id', $auditAr->id)
                ->where('categories.0.audit_types', ['Audit AR', 'Audit Biaya', 'Audit Kas'])
            );

        // Auditor: filter by explicit audit_type
        $this->actingAs($auditor)
            ->get(route('auditor.audits.index', ['audit_type' => 'Audit AR']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auditor/Audits/Index')
                ->has('audits', 1)
                ->where('audits.0.id', $auditAr->id)
                ->where('audits.0.audit_date_raw', '2026-12-24')
                ->where('categories.0.audit_types', ['Audit AR', 'Audit Biaya', 'Audit Kas'])
            );

        // Date range & period filtering
        $auditNov = Audit::create([
            'audit_number' => '301/INTERNAL AUDIT/AF/XI/2026',
            'title'        => 'Audit Kas November',
            'category_id'  => $financeCat->id,
            'audit_type'   => 'Audit Kas',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
            'audit_date'   => '2026-11-15',
            'status'       => 'PLANNED',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.audits.index', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('audits', 1)
                ->where('audits.0.id', $auditNov->id)
                ->where('audits.0.audit_date_raw', '2026-11-15')
            );

        $this->actingAs($coordinator)
            ->get(route('coordinator.audits.index', ['month' => '11', 'year' => '2026']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('audits', 1)
                ->where('audits.0.id', $auditNov->id)
            );

        // Findings presence filter (with_findings / without_findings)
        Finding::create([
            'audit_id'       => $auditAr->id,
            'category_id'    => $financeCat->id,
            'finding'        => 'Selisih piutang belum direkonsiliasi',
            'recommendation' => 'Lakukan rekonsiliasi piutang bulanan',
            'severity'       => Finding::SEVERITY_MINOR,
            'status'         => Finding::STATUS_OPEN,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.audits.index', ['findings_filter' => 'with_findings']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('audits', 1)
                ->where('audits.0.id', $auditAr->id)
                ->where('audits.0.findings_count', 1)
            );

        $this->actingAs($coordinator)
            ->get(route('coordinator.audits.index', ['findings_filter' => 'without_findings']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('audits', 2)
            );

        $this->actingAs($auditor)
            ->get(route('auditor.audits.index', ['findings_filter' => 'with_findings']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('audits', 1)
                ->where('audits.0.id', $auditAr->id)
            );
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }
}
