<?php

namespace App\Console\Commands;

use App\Models\ActionPlan;
use App\Models\Audit;
use App\Models\Finding;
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
                            {--force : Abaikan batas pengiriman sekali per hari untuk test/trigger manual}';

    /**
     * The console command description.
     */
    protected $description = 'Kirim pengingat WhatsApp otomatis Action Plan (MINOR H-1, MEDIUM H-3, MAJOR H-5, Overdue) dan jadwal audit H-1';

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
        $today = Carbon::now('Asia/Jakarta')->startOfDay();

        $totalSent = 0;
        $upcomingMatched = 0;
        $overdueMatched = 0;
        $unfilledMatched = 0;

        $this->info("=== Memulai Pengiriman Pengingat WhatsApp (Mode: {$type}) ===");
        $this->info('Waktu: ' . Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s') . ' WIB');

        // Always sync past-due active Action Plans into OVERDUE status first
        $syncedOverdue = ActionPlan::syncOverdueStatuses($today);
        if ($syncedOverdue > 0) {
            $this->info("Status OVERDUE diperbarui otomatis untuk {$syncedOverdue} Action Plan.");
        }

        // 1. Pengingat Pra-Deadline Action Plan berdasarkan Severity:
        //    MINOR = H-1, MEDIUM = H-3, MAJOR = H-5 (+ Hari H / H-0)
        if (in_array($type, ['all', 'deadline'], true)) {
            $this->line("\n[1/4] Mengecek Action Plan mendekati deadline (MINOR H-1, MEDIUM H-3, MAJOR H-5, Hari H)...");

            $maxLookahead = max(ActionPlan::REMINDER_DAYS_BY_SEVERITY);
            $candidatePlans = ActionPlan::with([
                'finding.audit.store',
                'finding.audit.category',
                'finding.audit.auditor',
                'finding.audit.auditors',
                'finding.category',
            ])
                ->whereIn('status', ['OPEN', 'IN_PROGRESS'])
                ->whereNotNull('deadline')
                ->whereBetween('deadline', [
                    $today->toDateString(),
                    $today->copy()->addDays($maxLookahead)->toDateString(),
                ])
                ->whereHas('finding', fn ($q) => $q
                    ->where('status', '!=', Finding::STATUS_CLOSED)
                    ->whereNotIn('severity', Finding::NON_SLA_SEVERITIES))
                ->get();

            foreach ($candidatePlans as $plan) {
                $reminderCode = $plan->dueUpcomingReminderCode($today);
                if ($reminderCode === null) {
                    continue;
                }

                $upcomingMatched++;

                if (!$force && $plan->wasRemindedTodayWith($reminderCode, $today)) {
                    $this->line("  - Skip AP #{$plan->id} ({$reminderCode}): sudah terkirim hari ini.");
                    continue;
                }

                $result = WhatsAppService::sendActionPlanReminder($plan, 'UPCOMING', $reminderCode);
                $sent = $result['sent'];
                $totalSent += $sent;

                if ($sent > 0) {
                    $plan->update([
                        'last_reminder_sent_at' => now(),
                        'last_reminder_type'    => $reminderCode,
                    ]);
                }

                $auditNo = $plan->finding?->audit?->audit_number ?? '-';
                $severity = $plan->finding?->severity ?? '-';
                $this->line("  [{$severity} {$reminderCode}] Sent to {$sent} recipient(s) for Audit: {$auditNo}");
            }

            $this->info("Ditemukan: {$upcomingMatched} Action Plan tepat jadwal pengingat hari ini.");
        }

        // 2. Pengingat Action Plan OVERDUE (Melewati Deadline)
        if (in_array($type, ['all', 'overdue'], true)) {
            $this->line("\n[2/4] Mengecek Action Plan yang OVERDUE (Melewati Deadline)...");

            $overduePlans = ActionPlan::with([
                'finding.audit.store',
                'finding.audit.category',
                'finding.audit.auditor',
                'finding.audit.auditors',
                'finding.category',
            ])
                ->overdue()
                ->get();

            $overdueMatched = $overduePlans->count();
            $this->info("Ditemukan: {$overdueMatched} Action Plan OVERDUE.");

            foreach ($overduePlans as $plan) {
                if ($plan->status !== 'OVERDUE') {
                    $plan->update(['status' => 'OVERDUE']);
                }

                if (!$force && $plan->wasRemindedTodayWith('OVERDUE', $today)) {
                    $this->line("  - Skip AP #{$plan->id} (OVERDUE): sudah terkirim hari ini.");
                    continue;
                }

                $result = WhatsAppService::sendActionPlanReminder($plan, 'OVERDUE', 'OVERDUE');
                $sent = $result['sent'];
                $totalSent += $sent;

                if ($sent > 0) {
                    $plan->update([
                        'last_reminder_sent_at' => now(),
                        'last_reminder_type'    => 'OVERDUE',
                    ]);
                }

                $storeName = $plan->finding?->audit?->store?->name ?? '-';
                $this->line("  [OVERDUE] Sent to {$sent} recipient(s) for Unit: {$storeName}");
            }
        }

        // 3. Pengingat Temuan aktif yang belum diisi Action Plan (> 24 jam)
        if (in_array($type, ['all', 'unfilled'], true)) {
            $this->line("\n[3/4] Mengecek temuan aktif yang belum diisi Action Plan (> 24 jam)...");

            $unfilledPlans = ActionPlan::with([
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

            $unfilledMatched = $unfilledPlans->count();
            $this->info("Ditemukan: {$unfilledMatched} Action Plan belum diisi.");

            foreach ($unfilledPlans as $plan) {
                if (!$force && $plan->wasRemindedTodayWith('UNFILLED', $today)) {
                    $this->line("  - Skip AP #{$plan->id} (UNFILLED): sudah terkirim hari ini.");
                    continue;
                }

                $result = WhatsAppService::sendActionPlanReminder($plan, 'UNFILLED', 'UNFILLED');
                $sent = $result['sent'];
                $totalSent += $sent;

                if ($sent > 0) {
                    $plan->update([
                        'last_reminder_sent_at' => now(),
                        'last_reminder_type'    => 'UNFILLED',
                    ]);
                }

                $storeName = $plan->finding?->audit?->store?->name ?? '-';
                $this->line("  [UNFILLED] Sent to {$sent} recipient(s) for Unit: {$storeName}");
            }
        }

        // 4. Pengingat Audit H-1 (Jadwal besok hari)
        if (in_array($type, ['all', 'audit'], true)) {
            $this->line("\n[4/4] Mengecek jadwal Audit yang akan berlangsung besok (H-1)...");

            $tomorrow = $today->copy()->addDay()->toDateString();
            $upcomingAudits = Audit::with(['store.auditees', 'auditor'])
                ->where('status', 'PLANNED')
                ->whereDate('audit_date', $tomorrow)
                ->get();

            $this->info("Ditemukan: {$upcomingAudits->count()} Audit terjadwal besok ({$tomorrow}).");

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
