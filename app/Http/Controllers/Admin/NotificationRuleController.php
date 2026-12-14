<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\NotificationRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationRuleController extends Controller
{
    public function index(): Response
    {
        $rules = NotificationRule::query()
            ->orderByRaw("CASE WHEN rule_scope = 'ACTION_PLAN' THEN 0 ELSE 1 END")
            ->orderByDesc('days_before')
            ->orderBy('send_time')
            ->get();

        return Inertia::render('Admin/NotificationRules/Index', [
            'rules' => $rules,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRule($request);

        $rule = NotificationRule::create($validated);

        if ($rule->rule_scope === NotificationRule::SCOPE_AUDIT_SCHEDULE) {
            Audit::active()->get()->each->syncNotificationSchedules();
        }

        return back()->with('success', 'Aturan notifikasi baru berhasil ditambahkan.');
    }

    public function update(Request $request, NotificationRule $notificationRule): RedirectResponse
    {
        $validated = $this->validateRule($request);

        $notificationRule->update($validated);

        if ($notificationRule->rule_scope === NotificationRule::SCOPE_AUDIT_SCHEDULE) {
            Audit::active()->get()->each->syncNotificationSchedules();
        }

        return back()->with('success', 'Aturan notifikasi berhasil diperbarui.');
    }

    public function toggleActive(NotificationRule $notificationRule): RedirectResponse
    {
        $notificationRule->update([
            'is_active' => !$notificationRule->is_active,
        ]);

        if ($notificationRule->rule_scope === NotificationRule::SCOPE_AUDIT_SCHEDULE) {
            Audit::active()->get()->each->syncNotificationSchedules();
        }

        return back()->with('success', 'Status aturan notifikasi berhasil diubah.');
    }

    public function destroy(NotificationRule $notificationRule): RedirectResponse
    {
        $notificationRule->delete();

        return back()->with('success', 'Aturan notifikasi berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateRule(Request $request): array
    {
        $validated = $request->validate([
            'name'           => 'required|string|max:80',
            'rule_scope'     => 'required|in:AUDIT_SCHEDULE,ACTION_PLAN',
            'severity'       => 'nullable|in:MINOR,MEDIUM,MAJOR,ALL,OVERDUE,UNFILLED',
            'days_before'    => 'required|integer|min:0|max:90',
            'send_time'      => 'required|string|regex:/^\d{2}:\d{2}$/',
            'channel'        => 'required|in:whatsapp,email,dashboard',
            'recipient_type' => 'required|in:all,auditee,auditor,coordinator',
            'is_active'      => 'boolean',
        ]);

        if ($validated['rule_scope'] === NotificationRule::SCOPE_AUDIT_SCHEDULE) {
            $validated['severity'] = null;
        } else {
            $validated['severity'] = $validated['severity'] ?: 'ALL';
            if (in_array($validated['severity'], ['OVERDUE', 'UNFILLED'], true)) {
                $validated['days_before'] = 0;
            }
        }

        return $validated;
    }
}
