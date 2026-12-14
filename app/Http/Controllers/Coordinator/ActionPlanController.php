<?php

namespace App\Http\Controllers\Coordinator;

use App\Console\Commands\SendAuditReminders;
use App\Http\Controllers\Controller;
use App\Models\ActionPlan;
use App\Models\NotificationRule;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ActionPlanController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        ActionPlan::syncOverdueStatuses();

        $activeRules = NotificationRule::actionPlan()
            ->active()
            ->where('channel', 'whatsapp')
            ->orderByDesc('days_before')
            ->orderBy('send_time')
            ->get();

        $actionPlans = ActionPlan::with([
            'finding.audit.store',
            'finding.audit.category',
            'finding.audit.auditor',
            'finding.audit.auditors',
            'finding.category',
        ])
            ->whereHas('finding', fn ($q) => $q->visibleToUser($user))
            ->get()
            ->map(function (ActionPlan $ap) use ($activeRules) {
                $effectiveStatus = $ap->effectiveStatus();
                $recipients = WhatsAppService::resolveActionPlanReminderRecipients($ap);

                return [
                    'id'                    => $ap->id,
                    'finding_id'            => $ap->finding_id,
                    'audit_number'          => $ap->finding?->audit?->audit_number ?? '—',
                    'store'                 => $ap->finding?->audit?->store?->name ?? '—',
                    'category'              => $ap->finding?->audit?->category?->name ?? $ap->finding?->category?->name ?? '—',
                    'auditor_name'          => $ap->finding?->audit?->auditor?->name ?? '—',
                    'severity'              => $ap->finding?->severity ?? '—',
                    'finding'               => Str::limit((string) ($ap->finding?->finding ?? ''), 80),
                    'action_plan'           => $ap->action_plan,
                    'response'              => $ap->response,
                    'pic'                   => $ap->pic,
                    'deadline'              => $ap->deadline?->format('d M Y'),
                    'deadline_iso'          => $ap->deadline?->format('Y-m-d'),
                    'days_until_deadline'   => $ap->daysUntilDeadline(),
                    'is_overdue'            => $ap->isOverdue(),
                    'status'                => $ap->status,
                    'effective_status'      => $effectiveStatus,
                    'finding_status'        => $ap->finding?->status ?? '—',
                    'reminder_rule'         => $ap->configuredReminderLabel($activeRules),
                    'last_reminder_sent_at' => $ap->last_reminder_sent_at?->copy()->timezone('Asia/Jakarta')->format('d M Y H:i'),
                    'last_reminder_type'    => $ap->last_reminder_type,
                    'recipient_names'       => $recipients->pluck('name')->values()->all(),
                ];
            })
            ->sortBy(function (array $row) {
                $rank = match ($row['effective_status']) {
                    'OVERDUE'     => 0,
                    'OPEN'        => $row['deadline_iso'] ? 1 : 2,
                    'IN_PROGRESS' => $row['deadline_iso'] ? 1 : 2,
                    default       => 3,
                };
                $daysKey = $row['days_until_deadline'] !== null ? sprintf('%06d', $row['days_until_deadline'] + 100000) : '999999';

                return sprintf('%d-%s-%08d', $rank, $daysKey, 99999999 - $row['id']);
            })
            ->values();

        return Inertia::render('Coordinator/ActionPlans/Index', [
            'action_plans'              => $actionPlans,
            'reminder_schedule_summary' => ActionPlan::summarizeActiveScheduleRules($activeRules),
            'notification_rules_url'    => route('coordinator.notification-rules.index', ['tab' => 'action_plan']),
        ]);
    }

    public function update(Request $request, ActionPlan $actionPlan): RedirectResponse
    {
        $validated = $request->validate([
            'status'   => 'required|in:OPEN,IN_PROGRESS,COMPLETED,OVERDUE',
            'pic'      => 'nullable|string|max:255',
            'deadline' => 'nullable|date',
        ]);

        $actionPlan->update($validated);

        return back()->with('success', 'Status Action Plan berhasil diperbarui.');
    }

    /**
     * Send instant WhatsApp reminder for specific Action Plan to Auditor(s) & Coordinator(s).
     */
    public function sendReminder(ActionPlan $actionPlan): RedirectResponse
    {
        $type = $actionPlan->isOverdue()
            ? 'OVERDUE'
            : (empty($actionPlan->action_plan) ? 'UNFILLED' : 'UPCOMING');

        $daysUntil = $actionPlan->daysUntilDeadline();
        $reminderCode = match (true) {
            $type === 'OVERDUE'  => 'OVERDUE',
            $type === 'UNFILLED' => 'UNFILLED',
            $daysUntil !== null && $daysUntil >= 0 => 'H-' . $daysUntil,
            default              => 'MANUAL',
        };

        $result = WhatsAppService::sendActionPlanReminder($actionPlan, $type, $reminderCode);

        if ($result['sent'] > 0) {
            $actionPlan->update([
                'last_reminder_sent_at' => now(),
                'last_reminder_type'    => $reminderCode,
            ]);

            $names = implode(', ', $result['recipients']);

            return back()->with('success', "Pengingat WhatsApp berhasil dikirim ke {$result['sent']} penerima ({$names}).");
        }

        return back()->with('warning', $result['reason'] ?: 'Pesan WhatsApp tidak terkirim.');
    }

    /**
     * Trigger batch reminder cron command manually from coordinator.
     */
    public function broadcastReminders(): RedirectResponse
    {
        Artisan::call('audit:send-reminders', ['--force' => true]);
        $summary = SendAuditReminders::$lastSummary;

        $totalMatched = $summary['upcoming_plans'] + $summary['overdue_plans'] + $summary['unfilled_plans'];
        if ($summary['messages_sent'] > 0) {
            return back()->with(
                'success',
                "Pengingat WA berhasil dikirim ({$summary['messages_sent']} pesan: {$summary['overdue_plans']} overdue, {$summary['upcoming_plans']} jadwal H-1/H-3/H-5, {$summary['unfilled_plans']} belum diisi)."
            );
        }

        if ($totalMatched === 0) {
            return back()->with(
                'warning',
                'Tidak ada Action Plan yang masuk jadwal pengingat hari ini (Minor H-1, Medium H-3, Major H-5, atau Overdue).'
            );
        }

        return back()->with(
            'warning',
            "Ditemukan {$totalMatched} Action Plan namun 0 pesan terkirim. Pastikan nomor WA Auditor/Koordinator dan koneksi WagHub aktif."
        );
    }
}
