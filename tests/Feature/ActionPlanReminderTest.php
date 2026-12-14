<?php

namespace Tests\Feature;

use App\Models\ActionPlan;
use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\Finding;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ActionPlanReminderTest extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.waghub.url'   => 'https://waghub.example.test',
            'services.waghub.token' => 'test-token-12345',
        ]);
    }

    public function test_overdue_status_auto_syncs_and_excludes_today_closed_and_non_sla(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 0, 0, 'Asia/Jakarta'));

        $admin = $this->makeUser('admin', '0811000001');
        $auditor = $this->makeUser('auditor', '0811000002');
        $category = AuditCategory::create(['name' => 'Audit Retail', 'code' => 'RET', 'is_active' => true]);
        $store = Store::create(['code' => 'CS-TST', 'name' => 'CS TEST', 'business_entity' => 'CV. COMPLETE SELULAR']);

        $audit = Audit::create([
            'audit_number' => 'AUD-RET/001/XII/2026',
            'category_id'  => $category->id,
            'audit_date'   => '2026-12-01',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
        ]);

        // 1. Overdue OPEN plan (yesterday) -> must become OVERDUE
        $overdueFinding = $this->makeFinding($audit, $category, Finding::SEVERITY_MINOR, Finding::STATUS_OPEN);
        $overduePlan = $overdueFinding->actionPlan()->create([
            'action_plan' => 'Perbaiki SOP kasir',
            'pic'         => 'Kepala Toko',
            'deadline'    => '2026-12-13',
            'status'      => 'OPEN',
        ]);

        // 2. Due TODAY -> must NOT be overdue
        $todayFinding = $this->makeFinding($audit, $category, Finding::SEVERITY_MINOR, Finding::STATUS_IN_PROGRESS);
        $todayPlan = $todayFinding->actionPlan()->create([
            'action_plan' => 'Cek stok harian',
            'pic'         => 'SPV',
            'deadline'    => '2026-12-14',
            'status'      => 'IN_PROGRESS',
        ]);

        // 3. Past deadline but Finding is CLOSED -> effective_status COMPLETED, not overdue
        $closedFinding = $this->makeFinding($audit, $category, Finding::SEVERITY_MINOR, Finding::STATUS_CLOSED);
        $closedPlan = $closedFinding->actionPlan()->create([
            'action_plan' => 'Sudah selesai',
            'pic'         => 'SPV',
            'deadline'    => '2026-12-05',
            'status'      => 'IN_PROGRESS',
        ]);

        // 4. Past deadline but CONTINUOUS (non-SLA) -> not overdue
        $continuousFinding = $this->makeFinding($audit, $category, Finding::SEVERITY_CONTINUOUS, Finding::STATUS_IN_PROGRESS);
        $continuousPlan = $continuousFinding->actionPlan()->create([
            'action_plan' => 'Monitoring berkelanjutan',
            'pic'         => 'GA',
            'deadline'    => '2026-12-01',
            'status'      => 'IN_PROGRESS',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.action-plans.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/ActionPlans/Index')
                ->has('action_plans', 4)
                // Overdue sorted first
                ->where('action_plans.0.id', $overduePlan->id)
                ->where('action_plans.0.effective_status', 'OVERDUE')
                ->where('action_plans.0.is_overdue', true)
                ->where('action_plans.0.days_until_deadline', -1)
            );

        $this->assertSame('OVERDUE', $overduePlan->fresh()->status);
        $this->assertFalse($todayPlan->fresh()->isOverdue());
        $this->assertFalse($closedPlan->fresh()->isOverdue());
        $this->assertSame('COMPLETED', $closedPlan->fresh()->effectiveStatus());
        $this->assertFalse($continuousPlan->fresh()->isOverdue());

        Carbon::setTestNow();
    }

    public function test_severity_based_reminders_send_to_auditor_and_category_coordinator_without_auditee(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 8, 0, 0, 'Asia/Jakarta'));

        Http::fake([
            'https://waghub.example.test/*' => Http::response(['status' => 'ok'], 200),
        ]);

        $retailCategory = AuditCategory::create(['name' => 'Audit Retail', 'code' => 'RET', 'is_active' => true]);
        $financeCategory = AuditCategory::create(['name' => 'Audit Finance', 'code' => 'FIN', 'is_active' => true]);

        $auditor = $this->makeUser('auditor', '0812000001');
        $retailCoordinator = $this->makeUser('coordinator', '0812000002', [$retailCategory->id]);
        $financeCoordinator = $this->makeUser('coordinator', '0812000003', [$financeCategory->id]);

        // Store intentionally has ZERO auditees
        $store = Store::create(['code' => 'CS-01', 'name' => 'CS CIREBON', 'business_entity' => 'CV. COMPLETE SELULAR']);

        $audit = Audit::create([
            'audit_number' => 'AUD-RET/010/XII/2026',
            'category_id'  => $retailCategory->id,
            'audit_date'   => '2026-12-01',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
        ]);

        // Exact scheduled reminder targets today (2026-12-14):
        // MINOR H-1 => 2026-12-15
        $minorDue = $this->makeFinding($audit, $retailCategory, Finding::SEVERITY_MINOR, Finding::STATUS_OPEN)
            ->actionPlan()->create(['action_plan' => 'Minor H-1', 'deadline' => '2026-12-15', 'status' => 'OPEN']);
        // MINOR H-3 => 2026-12-17 (must NOT trigger today)
        $minorNotDue = $this->makeFinding($audit, $retailCategory, Finding::SEVERITY_MINOR, Finding::STATUS_OPEN)
            ->actionPlan()->create(['action_plan' => 'Minor H-3', 'deadline' => '2026-12-17', 'status' => 'OPEN']);

        // MEDIUM H-3 => 2026-12-17
        $mediumDue = $this->makeFinding($audit, $retailCategory, Finding::SEVERITY_MEDIUM, Finding::STATUS_OPEN)
            ->actionPlan()->create(['action_plan' => 'Medium H-3', 'deadline' => '2026-12-17', 'status' => 'OPEN']);
        // MEDIUM H-1 => 2026-12-15 (must NOT trigger today)
        $mediumNotDue = $this->makeFinding($audit, $retailCategory, Finding::SEVERITY_MEDIUM, Finding::STATUS_OPEN)
            ->actionPlan()->create(['action_plan' => 'Medium H-1', 'deadline' => '2026-12-15', 'status' => 'OPEN']);

        // MAJOR H-5 => 2026-12-19
        $majorDue = $this->makeFinding($audit, $retailCategory, Finding::SEVERITY_MAJOR, Finding::STATUS_OPEN)
            ->actionPlan()->create(['action_plan' => 'Major H-5', 'deadline' => '2026-12-19', 'status' => 'OPEN']);
        // MAJOR H-3 => 2026-12-17 (must NOT trigger today)
        $majorNotDue = $this->makeFinding($audit, $retailCategory, Finding::SEVERITY_MAJOR, Finding::STATUS_OPEN)
            ->actionPlan()->create(['action_plan' => 'Major H-3', 'deadline' => '2026-12-17', 'status' => 'OPEN']);

        // OVERDUE => 2026-12-12
        $overdueDue = $this->makeFinding($audit, $retailCategory, Finding::SEVERITY_MINOR, Finding::STATUS_OPEN)
            ->actionPlan()->create(['action_plan' => 'Sudah telat', 'deadline' => '2026-12-12', 'status' => 'OPEN']);

        Artisan::call('audit:send-reminders', ['--type' => 'all']);

        // 4 due plans (minor H-1, medium H-3, major H-5, overdue) x 2 recipients (auditor + retailCoordinator) = 8 messages
        Http::assertSentCount(8);

        // Ensure Finance coordinator (unrelated category) was NOT spammed
        Http::assertNotSent(fn ($request) => ($request['recipient']['value'] ?? '') === '0812000003');

        // Verify exact tracking saved on due plans and untouched on non-due plans
        $this->assertSame('H-1', $minorDue->fresh()->last_reminder_type);
        $this->assertNull($minorNotDue->fresh()->last_reminder_type);
        $this->assertSame('H-3', $mediumDue->fresh()->last_reminder_type);
        $this->assertNull($mediumNotDue->fresh()->last_reminder_type);
        $this->assertSame('H-5', $majorDue->fresh()->last_reminder_type);
        $this->assertNull($majorNotDue->fresh()->last_reminder_type);
        $this->assertSame('OVERDUE', $overdueDue->fresh()->last_reminder_type);
        $this->assertSame('OVERDUE', $overdueDue->fresh()->status);

        // Running again on the same day without --force must NOT send duplicate messages
        Artisan::call('audit:send-reminders', ['--type' => 'all']);
        Http::assertSentCount(8);

        Carbon::setTestNow();
    }

    public function test_manual_send_reminder_from_coordinator_sends_to_auditor_and_coordinator(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 0, 0, 'Asia/Jakarta'));

        Http::fake([
            'https://waghub.example.test/*' => Http::response(['status' => 'ok'], 200),
        ]);

        $category = AuditCategory::create(['name' => 'Audit Distribusi', 'code' => 'DIS', 'is_active' => true]);
        $auditor = $this->makeUser('auditor', '0813000001');
        $coordinator = $this->makeUser('coordinator', '0813000002', [$category->id]);
        $store = Store::create(['code' => 'DEPO-CRB', 'name' => 'DEPO CIREBON', 'business_entity' => 'CV. COMPLETE SELULAR']);

        $audit = Audit::create([
            'audit_number' => 'AUD-DIS/001/XII/2026',
            'category_id'  => $category->id,
            'audit_date'   => '2026-12-01',
            'status'       => 'IN_PROGRESS',
            'store_id'     => $store->id,
            'auditor_id'   => $auditor->id,
        ]);

        $plan = $this->makeFinding($audit, $category, Finding::SEVERITY_MAJOR, Finding::STATUS_OPEN)
            ->actionPlan()->create([
                'action_plan' => 'Stock opname ulang',
                'pic'         => 'Kepala Gudang',
                'deadline'    => '2026-12-10',
                'status'      => 'OPEN',
            ]);

        $this->actingAs($coordinator)
            ->post(route('coordinator.action-plans.send-reminder', $plan))
            ->assertRedirect()
            ->assertSessionHas('success');

        Http::assertSentCount(2);
        $this->assertSame('OVERDUE', $plan->fresh()->last_reminder_type);
        $this->assertNotNull($plan->fresh()->last_reminder_sent_at);

        Carbon::setTestNow();
    }

    private function makeUser(string $role, string $phone, array $categoryIds = []): User
    {
        $user = User::factory()->create([
            'phone'     => $phone,
            'is_active' => true,
        ]);
        $user->assignRole(Role::findOrCreate($role, 'web'));

        if (!empty($categoryIds)) {
            $user->auditCategories()->sync($categoryIds);
        }

        return $user;
    }

    private function makeFinding(Audit $audit, AuditCategory $category, string $severity, string $status): Finding
    {
        return Finding::create([
            'audit_id'       => $audit->id,
            'category_id'    => $category->id,
            'finding'        => "Temuan {$severity}",
            'recommendation' => 'Perbaiki segera',
            'severity'       => $severity,
            'status'         => $status,
        ]);
    }
}
