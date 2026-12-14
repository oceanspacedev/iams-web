<?php

namespace App\Console\Commands;

use App\Models\ActionPlan;
use App\Models\Audit;
use App\Models\Finding;
use App\Models\NotificationRule;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendAuditReminders extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'audit:send-reminders
                            {--type=all : Jenis pengingat: all, deadline, overdue, unfilled, audit}
                            {--force : Abaikan batas jam kirim dan batas pengiriman sekali per hari untuk test/trigger manual}';

    /**
     * The console command description.
     */
    protected $description = 'Kirim pengingat WhatsApp otomatis Action Plan sesuai aturan Jadwal Notifikasi dan jadwal audit H-1';

    /**
     * Summary counters from the most recent execution (used by controllers for flash feedback).
     *
     * @var array{messages_sent: int, upcoming_plans: int, overdue_plans: int, unfilled_plans: int, synced_overdue: int}
     */
    public static array $lastSummary = [
        'messages_sent'  => 0,
        'upcoming_plans' => 0,
        'overdue_plans'  => 0,
        'unfilled_plans' => 0,
        'synced_overdue' => 0,
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $type = $this->option('type') ?: 'all';
        $force = (bool) $this->option('force');
        $nowWib = Carbon::now('Asia/Jakarta');
        $today = $nowWib->copy()->startOfDay();
        $nowTime = $nowWib->format('H:i');

        $totalSent = 0;
        $upcomingMatched = 0;
        $overdueMatched = 0;
        $unfilledMatched = 0;

        $this->info("=== Memulai Pengiriman Pengingat WhatsApp (Mode: {$type}) ===");
        $this->info('Waktu: ' . $nowWib->format('Y-m-d H:i:s') . ' WIB');

        // Always sync past-due active Action Plans into OVERDUE status first
        $syncedOverdue = ActionPlan::syncOverdueStatuses($today);
        if ($syncedOverdue > 0) {
            $this->info("Status OVERDUE diperbarui otomatis untuk {$syncedOverdue} Action Plan.");
        }

        // Load active Action Plan notification rules configured in "Jadwal Notifikasi"
        $rules = NotificationRule::actionPlan()
            ->active()
            ->where('channel', 'whatsapp')
            ->orderByDesc('days_before')
            ->orderBy('send_time')
            ->get();

        // Filter rules by --type option
        $matchingRules = $rules->filter(function (NotificationRule $rule) use ($type, $force, $nowTime) {
            if (!$force && $rule->send_time && $nowTime < $rule->send_time) {
                return false;
            }

            $severity = strtoupper((string) ($rule->severity ?: 'ALL'));

            return match ($type) {
                'deadline' => !in_array($severity, ['OVERDUE', 'UNFILLED'], true),
                'overdue'  => $severity === 'OVERDUE',
                'unfilled' => $severity === 'UNFILLED',
                'audit'    => false,
                default    => true,
            };
        });

        // 1-3. Execute each matching Action Plan NotificationRule
        foreach ($matchingRules as $rule) {
            $severity = strtoupper((string) ($rule->severity ?: 'ALL'));
            $recipientType = $rule->recipient_type ?: 'all';

            if ($severity === 'OVERDUE') {
                $plans = ActionPlan::with([
                    'finding.audit.store',
                    'finding.audit.category',
                    'finding.audit.auditor',
                    'finding.audit.auditors',
                    'finding.category',
                ])
                    ->overdue()
                    ->get();

                $overdueMatched += $plans->count();

                foreach ($plans as $plan) {
                    if ($plan->status !== 'OVERDUE') {
                        $plan->update(['status' => 'OVERDUE']);
                    }

                    if (!$force && $plan->wasRemindedTodayWith('OVERDUE', $today)) {
                        continue;
                    }

                    $result = WhatsAppService::sendActionPlanReminder($plan, 'OVERDUE', 'OVERDUE', $recipientType);
                    $sent = $result['sent'];
                    $totalSent += $sent;

                    if ($sent > 0) {
                        $plan->update([
                            'last_reminder_sent_at' => now(),
                            'last_reminder_type'    => 'OVERDUE',
                        ]);
                    }

                    $storeName = $plan->finding?->audit?->store?->name ?? '-';
                    $this->line("  [{$rule->name}] Sent to {$sent} recipient(s) for Unit: {$storeName}");
                }

                continue;
            }

            if ($severity === 'UNFILLED') {
                $plans = ActionPlan::with([
                    'finding.audit.store',
                    'finding.audit.category',
                    'finding.audit.auditor',
                    'finding.audit.auditors',
                    'finding.category',
                ])
                    ->where('status', 'OPEN')
                    ->where(function ($q) {
                        $q->whereNull('action_plan')->orWhere('action_plan', '');
                    })
                    ->whereHas('finding', fn ($q) => $q
                        ->where('status', '!=', Finding::STATUS_CLOSED)
                        ->whereNotIn('severity', Finding::NON_SLA_SEVERITIES)
                        ->where('created_at', '<=', now()->subDay()))
                    ->get();

                $unfilledMatched += $plans->count();

                foreach ($plans as $plan) {
                    if (!$force && $plan->wasRemindedTodayWith('UNFILLED', $today)) {
                        continue;
                    }

                    $result = WhatsAppService::sendActionPlanReminder($plan, 'UNFILLED', 'UNFILLED', $recipientType);
                    $sent = $result['sent'];
                    $totalSent += $sent;

                    if ($sent > 0) {
                        $plan->update([
                            'last_reminder_sent_at' => now(),
                            'last_reminder_type'    => 'UNFILLED',
                        ]);
                    }

                    $storeName = $plan->finding?->audit?->store?->name ?? '-';
                    $this->line("  [{$rule->name}] Sent to {$sent} recipient(s) for Unit: {$storeName}");
                }

                continue;
            }

            // Pre-deadline rule (MINOR, MEDIUM, MAJOR, or ALL) at exact days_before
            $targetDate = $today->copy()->addDays((int) $rule->days_before)->toDateString();
            $code = 'H-' . (int) $rule->days_before;

            $plansQuery = ActionPlan::with([
                'finding.audit.store',
                'finding.audit.category',
                'finding.audit.auditor',
                'finding.audit.auditors',
                'finding.category',
            ])
                ->whereIn('status', ['OPEN', 'IN_PROGRESS'])
                ->whereDate('deadline', $targetDate)
                ->whereHas('finding', function ($q) use ($severity) {
                    $q->where('status', '!=', Finding::STATUS_CLOSED)
                      ->whereNotIn('severity', Finding::NON_SLA_SEVERITIES);

                    if ($severity === Finding::SEVERITY_MAJOR) {
                        $q->whereIn('severity', [Finding::SEVERITY_MAJOR, Finding::SEVERITY_CRITICAL]);
                    } elseif ($severity !== 'ALL') {
                        $q->where('severity', $severity);
                    }
                });

            $plans = $plansQuery->get();
            $upcomingMatched += $plans->count();

            foreach ($plans as $plan) {
                if (!$force && $plan->wasRemindedTodayWith($code, $today)) {
                    continue;
                }

                $result = WhatsAppService::sendActionPlanReminder($plan, 'UPCOMING', $code, $recipientType);
                $sent = $result['sent'];
                $totalSent += $sent;

                if ($sent > 0) {
                    $plan->update([
                        'last_reminder_sent_at' => now(),
                        'last_reminder_type'    => $code,
                    ]);
                }

                $auditNo = $plan->finding?->audit?->audit_number ?? '-';
                $this->line("  [{$rule->name} / {$code}] Sent to {$sent} recipient(s) for Audit: {$auditNo}");
            }
        }

        // 4. Legacy fallback Audit H-1 check (only at 08:00 WIB or when --type=audit explicitly requested)
        if ($type === 'audit' || ($type === 'all' && ($force || $nowTime === '08:00'))) {
            $tomorrow = $today->copy()->addDay()->toDateString();
            $upcomingAudits = Audit::with(['store.auditees', 'auditor'])
                ->where('status', 'PLANNED')
                ->whereDate('audit_date', $tomorrow)
                ->get();

            foreach ($upcomingAudits as $audit) {
                $sent = WhatsAppService::notifyAuditH1Reminder($audit);
                $totalSent += $sent;
                $this->line("  [AUDIT H-1] Sent to {$sent} recipient(s) for Audit: {$audit->audit_number}");
            }
        }

        self::$lastSummary = [
            'messages_sent'  => $totalSent,
            'upcoming_plans' => $upcomingMatched,
            'overdue_plans'  => $overdueMatched,
            'unfilled_plans' => $unfilledMatched,
            'synced_overdue' => $syncedOverdue,
        ];

        $this->info("\n=== Selesai. Total pesan pengingat terkirim: {$totalSent} pesan ===");

        return Command::SUCCESS;
    }
}
