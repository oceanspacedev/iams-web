<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\Store;
use App\Models\User;
use App\Notifications\AuditClosureRequestedNotification;
use App\Notifications\AuditScheduledNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditClosureRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function migrateFreshUsing(): array
    {
        if (config('database.default') !== 'sqlite') {
            return [];
        }

        // The three MySQL-only severity enum alterations do not affect closure requests.
        $paths = array_filter(glob(database_path('migrations/*.php')), fn ($path) =>
            !str_contains(file_get_contents($path), 'MODIFY COLUMN'));
        return ['--path' => array_values($paths), '--realpath' => true];
    }

    public function test_request_and_mobile_approval_use_the_scheduled_coordinators(): void
    {
        Http::fake();
        config(['services.waghub.token' => 'test', 'services.waghub.url' => 'https://gateway.test']);
        $staff = $this->member('auditor', '1001');
        $coordinator = $this->member('coordinator', '1002');
        $other = $this->member('coordinator', '1003');
        $inactive = $this->member('coordinator', '1004');
        $inactive->update(['is_active' => false]);
        $audit = $this->audit($staff);
        $audit->auditors()->syncWithPivotValues([$staff->id, $coordinator->id, $inactive->id], ['is_scheduled' => true]);
        $audit->recordActingAuditor($other);

        $localOrigin = 'http://127.0.0.1:8000';
        $toggle = $localOrigin.route('audits.request-approval.toggle', $audit, false);
        $this->actingAs($staff)->post($toggle)->assertRedirect()->assertSessionHas('success');
        $submission = $audit->closureRequests()->sole();
        $url = $localOrigin.route('audit-approval.show', $submission->token, false);
        $this->assertEquals([$coordinator->id], DB::table('notifications')->pluck('notifiable_id')->all());
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['recipient']['value'] === '1002'
            && str_contains($r['message']['text'], $url));

        auth()->forgetGuards();
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->post($url.'/approve')->assertForbidden();
        $this->post($url.'/reject')->assertForbidden();
        $this->assertSame('PENDING', $submission->fresh()->status);

        // Simulate an unread notification sent by the previous broadcast implementation.
        $other->notify(new AuditClosureRequestedNotification($submission));
        $shared = app(HandleInertiaRequests::class)->share(request());
        $this->assertSame(0, $shared['notifications']()['db_unread_count']);

        $this->actingAs($coordinator)->get($url)->assertOk();
        $this->post($url.'/approve', ['reviewer_id' => $other->id])->assertRedirect($url);
        $this->assertEquals($coordinator->id, $submission->fresh()->reviewed_by);
        $this->assertSame('CLOSED', $audit->fresh()->status);
        $this->post($url.'/reject')->assertRedirect($url);
        $this->assertSame('APPROVED', $submission->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_request_requires_an_active_scheduled_coordinator(): void
    {
        Http::fake();
        $staff = $this->member('auditor', '1001');
        $other = $this->member('coordinator', '1002');
        $audit = $this->audit($staff);
        $audit->auditors()->syncWithPivotValues([$staff->id], ['is_scheduled' => true]);
        $audit->recordActingAuditor($other);

        $this->actingAs($staff)->post(route('audits.request-approval.toggle', $audit))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseEmpty('audit_closure_requests');
        $this->assertDatabaseEmpty('notifications');
        Http::assertNothingSent();
    }

    public function test_staff_can_switch_accounts_and_return_to_the_same_approval(): void
    {
        $staff = $this->member('auditor', '1001');
        $coordinator = $this->member('coordinator', '1002');
        $audit = $this->audit($staff);
        $audit->auditors()->syncWithPivotValues([$staff->id, $coordinator->id], ['is_scheduled' => true]);
        $submission = $audit->closureRequests()->create([
            'requested_by' => $staff->id, 'token' => 'LocalApprovalTest', 'status' => 'PENDING',
        ]);
        $url = route('audit-approval.show', $submission->token);
        $switch = route('audit-approval.switch-account', $submission->token, false);

        $this->actingAs($staff)->get(route('dashboard'))->assertRedirect(route('auditor.dashboard'));
        $this->actingAs($staff)->get($url)->assertForbidden()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('AuditApproval/SwitchAccount')->where('auth.user.name', $staff->name)
            ->where('switchUrl', $switch)->missing('audit')->missing('closureRequest'));
        $this->assertAuthenticatedAs($staff);
        $this->post($switch)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post(route('login'), ['email' => $coordinator->email, 'password' => 'password'])
            ->assertRedirect($url);
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('AuditApproval/Show')->where('authReviewer.id', $coordinator->id));
        $this->get(route('dashboard'))->assertRedirect(route('coordinator.dashboard'));
        $this->assertSame('PENDING', $submission->fresh()->status);
    }

    public function test_changing_the_team_changes_who_can_review_a_pending_request(): void
    {
        Http::fake();
        $staff = $this->member('auditor', '1001');
        $previous = $this->member('coordinator', '1002');
        $replacement = $this->member('coordinator', '1003');
        $audit = $this->audit($previous);
        $audit->auditors()->syncWithPivotValues([$staff->id, $previous->id], ['is_scheduled' => true]);

        $this->actingAs($staff)->post(route('audits.request-approval.toggle', $audit))->assertSessionHas('success');
        $submission = $audit->closureRequests()->sole();
        $url = route('audit-approval.show', $submission->token);
        $this->actingAs($previous)->put(route('coordinator.audits.update', $audit), [
            'audit_number' => $audit->audit_number, 'audit_date' => '2026-12-08',
            'store_id' => $audit->store_id, 'status' => 'PLANNED', 'auditor_ids' => [$staff->id, $replacement->id],
        ])->assertSessionHas('success');
        $this->get($url)->assertForbidden();
        $this->post($url.'/approve')->assertForbidden();
        $this->assertSame(0, app(HandleInertiaRequests::class)->share(request())['notifications']()['count']);
        $this->actingAs($replacement)->post($url.'/reject', ['review_note' => 'Mohon lengkapi dokumen.'])
            ->assertRedirect($url);
        $this->assertEquals($replacement->id, $submission->fresh()->reviewed_by);
        $this->assertSame('REJECTED', $submission->fresh()->status);
        $this->assertSame('PLANNED', $audit->fresh()->status);
    }

    public function test_migration_recovers_only_documented_legacy_assignments(): void
    {
        $staff = $this->member('auditor', '1001');
        $scheduled = $this->member('coordinator', '1002');
        $uploader = $this->member('coordinator', '1003');
        $audit = $this->audit($scheduled);
        $audit->auditors()->attach([$staff->id, $scheduled->id]);
        AuditScheduledNotification::dispatchForAudit($audit);
        $audit->auditors()->attach($uploader->id);
        $audit->update(['auditor_id' => $uploader->id]);

        (require database_path('migrations/2026_12_08_000001_mark_scheduled_audit_team_members.php'))->up();
        $this->assertEquals([$scheduled->id], $audit->closureCoordinators()->pluck('users.id')->all());
    }

    public function test_request_routes_automatically_to_category_coordinator_when_team_has_only_staff(): void
    {
        Http::fake();
        config(['services.waghub.token' => 'test', 'services.waghub.url' => 'https://gateway.test']);

        $finance = AuditCategory::create(['name' => 'Audit Finance', 'is_active' => true]);
        $distribusi = AuditCategory::create(['name' => 'Audit Distribusi & Online', 'is_active' => true]);

        $staff = $this->member('auditor', '2001');
        $financeCoord = $this->member('coordinator', '2002');
        $financeCoord->update(['audit_category_id' => $finance->id]);
        $financeCoord->auditCategories()->sync([$finance->id]);

        $otherCatCoord = $this->member('coordinator', '2003');
        $otherCatCoord->update(['audit_category_id' => $distribusi->id]);
        $otherCatCoord->auditCategories()->sync([$distribusi->id]);

        $dummyUnassignedCoord = $this->member('coordinator', '2004');

        $inactiveFinanceCoord = $this->member('coordinator', '2005');
        $inactiveFinanceCoord->update(['audit_category_id' => $finance->id, 'is_active' => false]);
        $inactiveFinanceCoord->auditCategories()->sync([$finance->id]);

        $audit = $this->audit($staff);
        $audit->update(['category_id' => $finance->id]);
        $audit->auditors()->syncWithPivotValues([$staff->id], ['is_scheduled' => true]);

        $this->actingAs($staff)
            ->post(route('audits.request-approval.toggle', $audit))
            ->assertRedirect()
            ->assertSessionHas('success');

        $submission = $audit->closureRequests()->sole();
        $url = route('audit-approval.show', $submission->token);

        // Only active Audit Finance coordinator gets notification & WA
        $this->assertEquals([$financeCoord->id], DB::table('notifications')->pluck('notifiable_id')->all());
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['recipient']['value'] === '2002');

        // Other category & dummy unassigned coordinator cannot approve
        $this->actingAs($otherCatCoord)->get($url)->assertForbidden();
        $this->actingAs($dummyUnassignedCoord)->get($url)->assertForbidden();
        $this->actingAs($inactiveFinanceCoord)->get($url)->assertForbidden();

        // Finance coordinator sees unread notification & can approve
        $this->actingAs($financeCoord)->get(route('coordinator.dashboard'))->assertOk();
        $shared = app(HandleInertiaRequests::class)->share(request());
        $this->assertSame(1, $shared['notifications']()['db_unread_count']);

        $this->actingAs($financeCoord)->get($url)->assertOk();
        $this->actingAs($financeCoord)->post($url . '/approve')->assertRedirect($url);
        $this->assertSame('CLOSED', $audit->fresh()->status);
        $this->assertEquals($financeCoord->id, $submission->fresh()->reviewed_by);
    }

    private function member(string $role, string $phone): User
    {
        $user = User::factory()->create(['phone' => $phone]);
        $user->assignRole(Role::findOrCreate($role, 'web'));
        return $user;
    }

    private function audit(User $lead): Audit
    {
        $store = Store::create(['code' => 'TEST', 'name' => 'Toko Uji']);
        return Audit::create([
            'audit_number' => 'TEST-01', 'audit_date' => now(), 'status' => 'PLANNED',
            'store_id' => $store->id, 'auditor_id' => $lead->id,
        ]);
    }
}
