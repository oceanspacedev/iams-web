<?php

namespace App\Services;

use App\Models\ActionPlan;
use App\Models\Audit;
use App\Models\AuditClosureRequest;
use App\Models\Evidence;
use App\Models\Finding;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    /**
     * Send WhatsApp text message via WagHub API gateway.
     */
    public static function send(string $phone, string $text, string $purpose = 'notification'): bool
    {
        $token = config('services.waghub.token');
        $url   = config('services.waghub.url');

        if (empty($token) || empty($phone)) {
            Log::warning("WhatsApp notification skipped: Missing token or phone number.", [
                'phone' => $phone,
            ]);
            return false;
        }

        // Clean phone number format
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);

        try {
            $endpoint = rtrim($url, '/') . '/api/v1/messages';

            $response = Http::withHeaders([
                'Accept'          => 'application/json',
                'Authorization'   => 'Bearer ' . $token,
                'Idempotency-Key' => uniqid('audit-', true),
                'Content-Type'    => 'application/json',
            ])->timeout(10)->post($endpoint, [
                'recipient' => [
                    'type'  => 'phone',
                    'value' => $cleanPhone,
                ],
                'message' => [
                    'type' => 'text',
                    'text' => $text,
                ],
                'purpose'          => $purpose,
                'mode'             => 'sync',
                'route_key'        => 'default',
                'client_reference' => 'auditflow-' . time(),
            ]);

            if ($response->successful()) {
                Log::info("WhatsApp message sent successfully to {$cleanPhone}");
                return true;
            }

            Log::error("WhatsApp gateway returned error", [
                'status' => $response->status(),
                'body'   => $response->body(),
                'phone'  => $cleanPhone,
            ]);
            return false;
        } catch (\Throwable $e) {
            Log::error("Failed to send WhatsApp message: " . $e->getMessage(), [
                'phone' => $cleanPhone,
            ]);
            return false;
        }
    }

    /**
     * Resolve WhatsApp recipients for a newly scheduled Audit.
     * - If auditor(s) are assigned: only the selected auditor(s).
     * - If no auditor is assigned yet: all active Coordinators and Auditors.
     *
     * @return array{is_unassigned: bool, recipients: \Illuminate\Support\Collection<int, User>, assigned_names: string}
     */
    public static function resolveAuditScheduledRecipients(Audit $audit): array
    {
        $audit->loadMissing(['auditor', 'auditors']);

        $assignedAuditors = collect();
        if ($audit->auditor) {
            $assignedAuditors->push($audit->auditor);
        }
        foreach ($audit->auditors as $member) {
            $assignedAuditors->push($member);
        }
        $assignedAuditors = $assignedAuditors->unique('id')->values();

        if ($assignedAuditors->isNotEmpty()) {
            return [
                'is_unassigned'  => false,
                'recipients'     => $assignedAuditors,
                'assigned_names' => $assignedAuditors->pluck('name')->implode(', '),
            ];
        }

        $broadcast = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['coordinator', 'auditor']))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return [
            'is_unassigned'  => true,
            'recipients'     => $broadcast,
            'assigned_names' => 'Belum ditentukan',
        ];
    }

    /**
     * Notify Auditor(s)/Coordinator(s) & Store Auditees when an Audit is scheduled.
     */
    public static function notifyAuditScheduled(Audit $audit): void
    {
        $audit->loadMissing(['store.auditees', 'category', 'auditor', 'auditors']);

        $resolved = self::resolveAuditScheduledRecipients($audit);
        $isUnassigned = $resolved['is_unassigned'];
        $recipients = $resolved['recipients'];
        $auditorName = $resolved['assigned_names'];

        $storeLabel = $audit->store
            ? $audit->store->name . ($audit->store->code ? " ({$audit->store->code})" : '')
            : 'Unit Audit';
        $categoryLabel = $audit->category?->name ?? '-';
        $dateLabel = $audit->audit_date?->format('d M Y') ?? '-';
        $notesLabel = $audit->notes ?: '-';
        $sentPhones = [];

        $portalUrl = self::portalUrl();

        // 1. Send to selected auditor(s), or all active coordinators & auditors if unassigned
        foreach ($recipients as $recipient) {
            $rawPhone = trim((string) ($recipient->phone ?? ''));
            if ($rawPhone === '') {
                continue;
            }
            $normalizedPhone = preg_replace('/[^0-9]/', '', $rawPhone);
            if ($normalizedPhone === '' || isset($sentPhones[$normalizedPhone])) {
                continue;
            }
            $sentPhones[$normalizedPhone] = true;

            if ($isUnassigned) {
                $msg = "📋 *JADWAL AUDIT BARU (BELUM ADA AUDITOR)*\n\n"
                    . "Halo *{$recipient->name}*,\n"
                    . "Terdapat jadwal audit baru yang belum ditentukan auditornya:\n\n"
                    . "• *No. Audit:* {$audit->audit_number}\n"
                    . "• *Kategori:* {$categoryLabel}\n"
                    . "• *Toko / Unit:* {$storeLabel}\n"
                    . "• *Tanggal:* {$dateLabel}\n"
                    . "• *Catatan:* {$notesLabel}\n\n"
                    . "Silakan login ke portal IAMS untuk melihat atau menindaklanjuti jadwal ini:\n"
                    . "{$portalUrl}\n\n"
                    . "_Sistem Audit (IAMS)_";
            } else {
                $msg = "📋 *PENUGASAN AUDIT BARU*\n\n"
                    . "Halo *{$recipient->name}*,\n"
                    . "Anda telah ditugaskan untuk melakukan pemeriksaan audit:\n\n"
                    . "• *No. Audit:* {$audit->audit_number}\n"
                    . "• *Kategori:* {$categoryLabel}\n"
                    . "• *Toko / Unit:* {$storeLabel}\n"
                    . "• *Tim Auditor:* {$auditorName}\n"
                    . "• *Tanggal:* {$dateLabel}\n"
                    . "• *Catatan:* {$notesLabel}\n\n"
                    . "Silakan login ke portal IAMS untuk melihat detail penugasan:\n"
                    . "{$portalUrl}\n\n"
                    . "_Sistem Audit (IAMS)_";
            }

            self::send($rawPhone, $msg);
        }

        // 2. Send to Store Auditees
        if ($audit->store && $audit->store->auditees) {
            foreach ($audit->store->auditees as $auditee) {
                $rawPhone = trim((string) ($auditee->phone ?? ''));
                if ($rawPhone === '') {
                    continue;
                }
                $normalizedPhone = preg_replace('/[^0-9]/', '', $rawPhone);
                if ($normalizedPhone === '' || isset($sentPhones[$normalizedPhone])) {
                    continue;
                }
                $sentPhones[$normalizedPhone] = true;

                $msg = "📢 *JADWAL AUDIT TOKO ANDA*\n\n"
                    . "Halo *{$auditee->name}* ({$audit->store->name}),\n"
                    . "Toko Anda telah dijadwalkan untuk audit pemeriksaan:\n\n"
                    . "• *No. Audit:* {$audit->audit_number}\n"
                    . "• *Auditor Bertugas:* {$auditorName}\n"
                    . "• *Tanggal Pelaksanaan:* {$dateLabel}\n\n"
                    . "Harap persiapkan seluruh dokumen dan operasional toko.\n"
                    . "Link IAMS: {$portalUrl}\n\n"
                    . "_Sistem Audit (IAMS)_";

                self::send($rawPhone, $msg);
            }
        }
    }

    private static function portalUrl(): string
    {
        if (app()->environment('local', 'testing')) {
            return rtrim(url('/'), '/') . '/';
        }

        $configured = trim((string) config('app.url', ''));
        if ($configured !== '' && !str_contains($configured, 'localhost') && !str_contains($configured, '127.0.0.1') && !str_ends_with($configured, '.test')) {
            return rtrim($configured, '/') . '/';
        }

        return 'https://iams.completeselular.com/';
    }

    /**
     * Send WhatsApp notification to the scheduled coordinators with direct mobile approval link.
     */
    public static function notifyClosureApprovalRequested(AuditClosureRequest $closureRequest, \Illuminate\Support\Collection $coordinators): void
    {
        $closureRequest->loadMissing(['audit.store', 'audit.category', 'audit.findings', 'requester']);

        $audit = $closureRequest->audit;
        if (!$audit) {
            return;
        }

        $approvalUrl = rtrim(self::portalUrl(), '/') . route('audit-approval.show', $closureRequest->token, false);
        $storeName = $audit->store?->name ?? 'Unit Audit';
        $categoryName = $audit->category?->name ?? '-';
        $dateLabel = $audit->audit_date?->format('d M Y') ?? '-';
        $requesterName = $closureRequest->requester?->name ?? 'Staff Audit';
        $findingsCount = $audit->findings?->count() ?? 0;
        $sentPhones = [];

        foreach ($coordinators as $coordinator) {
            $rawPhone = trim((string) ($coordinator->phone ?? ''));
            if ($rawPhone === '') {
                continue;
            }
            $normalizedPhone = preg_replace('/[^0-9]/', '', $rawPhone);
            if ($normalizedPhone === '' || isset($sentPhones[$normalizedPhone])) {
                continue;
            }
            $sentPhones[$normalizedPhone] = true;

            $msg = "📩 *REQUEST APPROVAL CLOSED AUDIT*\n\n"
                . "Halo *{$coordinator->name}*,\n"
                . "Staff audit mengajukan persetujuan *Closed* untuk audit berikut:\n\n"
                . "• *No. Audit:* {$audit->audit_number}\n"
                . "• *Kategori:* {$categoryName}\n"
                . "• *Toko / Unit:* {$storeName}\n"
                . "• *Tanggal Audit:* {$dateLabel}\n"
                . "• *Jumlah Temuan:* {$findingsCount} temuan\n"
                . "• *Diajukan Oleh:* {$requesterName}\n"
                . ($closureRequest->request_note ? "• *Catatan:* {$closureRequest->request_note}\n" : '')
                . "\nTap link berikut untuk review & approve Closed langsung dari HP:\n"
                . "{$approvalUrl}\n\n"
                . "_Sistem Audit (IAMS)_";

            self::send($rawPhone, $msg);
        }
    }

    /**
     * Notify requester via WhatsApp when Coordinator approves or rejects closure request.
     */
    public static function notifyClosureApprovalResult(AuditClosureRequest $closureRequest): void
    {
        $closureRequest->loadMissing(['audit.store', 'requester', 'reviewer']);

        $requester = $closureRequest->requester;
        $rawPhone = trim((string) ($requester?->phone ?? ''));
        if ($rawPhone === '' || !$closureRequest->audit) {
            return;
        }

        $audit = $closureRequest->audit;
        $storeName = $audit->store?->name ?? 'Unit Audit';
        $reviewerName = $closureRequest->reviewer?->name ?? 'Koordinator Audit';
        $isApproved = $closureRequest->status === 'APPROVED';
        $portalUrl = self::portalUrl();

        if ($isApproved) {
            $msg = "✅ *APPROVAL CLOSED AUDIT DISETUJUI*\n\n"
                . "Halo *{$requester->name}*,\n"
                . "Pengajuan Closed audit Anda telah disetujui oleh *{$reviewerName}*:\n\n"
                . "• *No. Audit:* {$audit->audit_number}\n"
                . "• *Toko / Unit:* {$storeName}\n"
                . "• *Status Audit:* CLOSED\n"
                . ($closureRequest->review_note ? "• *Catatan:* {$closureRequest->review_note}\n" : '')
                . "\nPortal IAMS: {$portalUrl}\n"
                . "_Sistem Audit (IAMS)_";
        } else {
            $msg = "↩️ *REQUEST APPROVAL AUDIT DIKEMBALIKAN*\n\n"
                . "Halo *{$requester->name}*,\n"
                . "Pengajuan Closed audit Anda dikembalikan oleh *{$reviewerName}*:\n\n"
                . "• *No. Audit:* {$audit->audit_number}\n"
                . "• *Toko / Unit:* {$storeName}\n"
                . ($closureRequest->review_note ? "• *Alasan / Catatan:* {$closureRequest->review_note}\n" : '')
                . "\nSilakan cek kembali di portal IAMS: {$portalUrl}\n"
                . "_Sistem Audit (IAMS)_";
        }

        self::send($rawPhone, $msg);
    }

    /**
     * Notify Store Auditees when a new Finding is recorded.
     */
    public static function notifyFindingCreated(Finding $finding): void
    {
        $finding->loadMissing(['audit.store.auditees', 'category']);

        $store = $finding->audit->store ?? null;
        if (!$store || !$store->auditees) return;

        foreach ($store->auditees as $auditee) {
            if (!empty($auditee->phone)) {
                $loss = $finding->loss_amount > 0 ? \App\Models\Finding::formatRupiah($finding->loss_amount) : "-";
                $surplus = $finding->surplus_amount > 0 ? \App\Models\Finding::formatRupiah($finding->surplus_amount) : "-";

                $categoryName = $finding->category?->name ?? 'Audit Umum';
                $msg = "⚠️ *TEMUAN AUDIT BARU (FINDING)*\n\n"
                    . "Halo *{$auditee->name}* ({$store->name}),\n"
                    . "Terdapat temuan audit baru yang memerlukan tindak lanjut:\n\n"
                    . "• *No. Audit:* {$finding->audit->audit_number}\n"
                    . "• *Kategori:* {$categoryName}\n"
                    . "• *Severity:* [{$finding->severity}]\n"
                    . "• *NBH (Nilai Barang Hilang):* {$loss}\n"
                    . "• *NBL (Nilai Barang Lebih):* {$surplus}\n"
                    . "• *Temuan:* {$finding->finding}\n"
                    . "• *Rekomendasi:* {$finding->recommendation}\n\n"
                    . "Mohon segera mengisi *Action Plan & Target Deadline* di portal Toko.\n"
                    . "_Sistem Audit (IAMS)_";

                self::send($auditee->phone, $msg);
            }
        }
    }

    /**
     * Notify Auditor when Store uploads improvement evidence.
     */
    public static function notifyEvidenceUploaded(Evidence $evidence): void
    {
        $evidence->loadMissing(['finding.audit.auditor', 'finding.audit.store', 'uploader']);

        $auditor = $evidence->finding->audit->auditor ?? null;
        $store   = $evidence->finding->audit->store ?? null;

        if ($auditor && !empty($auditor->phone)) {
            $msg = "📤 *BUKTI PERBAIKAN DIUNGGAH*\n\n"
                . "Halo *{$auditor->name}*,\n"
                . "Toko *{$store->name}* telah mengunggah bukti perbaikan:\n\n"
                . "• *No. Audit:* {$evidence->finding->audit->audit_number}\n"
                . "• *Temuan:* " . \Illuminate\Support\Str::limit($evidence->finding->finding, 70) . "\n"
                . "• *Keterangan Bukti:* {$evidence->description}\n"
                . "• *Diunggah Oleh:* " . ($evidence->uploader->name ?? 'Toko') . "\n\n"
                . "Silakan buka menu *Verification Queue* di portal Auditor untuk memverifikasi.\n"
                . "_Sistem Audit (IAMS)_";

            self::send($auditor->phone, $msg);
        }
    }

    /**
     * Notify Store when Evidence is Approved or Rejected.
     */
    public static function notifyEvidenceVerified(Evidence $evidence): void
    {
        $evidence->loadMissing(['finding.audit.store.auditees', 'verifier']);

        $store = $evidence->finding->audit->store ?? null;
        if (!$store || !$store->auditees) return;

        $isApproved = $evidence->verification_status === 'APPROVED';
        $icon = $isApproved ? "✅" : "❌";
        $statusText = $isApproved ? "DISETUJUI (APPROVED)" : "DITOLAK (REJECTED)";

        foreach ($store->auditees as $auditee) {
            if (!empty($auditee->phone)) {
                $msg = "{$icon} *STATUS VERIFIKASI BUKTI PERBAIKAN*\n\n"
                    . "Halo *{$auditee->name}* ({$store->name}),\n"
                    . "Bukti perbaikan temuan audit Anda telah diverifikasi:\n\n"
                    . "• *Status:* *{$statusText}*\n"
                    . "• *Temuan:* " . \Illuminate\Support\Str::limit($evidence->finding->finding, 70) . "\n"
                    . ($isApproved ? "" : "• *Alasan Penolakan:* " . ($evidence->rejection_reason ?: 'Harap perbaiki dan unggah ulang bukti yang valid.') . "\n")
                    . "\n_Sistem Audit (IAMS)_";

                self::send($auditee->phone, $msg);
            }
        }
    }

    /**
     * Notify Store when a Finding is Closed.
     */
    public static function notifyFindingClosed(Finding $finding): void
    {
        $finding->loadMissing(['audit.store.auditees', 'category']);

        $store = $finding->audit->store ?? null;
        if (!$store || !$store->auditees) return;

        foreach ($store->auditees as $auditee) {
            if (!empty($auditee->phone)) {
                $msg = "🎉 *TEMUAN AUDIT RESMI DITUTUP (CLOSED)*\n\n"
                    . "Halo *{$auditee->name}* ({$store->name}),\n"
                    . "Temuan audit berikut telah dinyatakan selesai & resmi ditutup oleh Auditor:\n\n"
                    . "• *No. Audit:* {$finding->audit->audit_number}\n"
                    . "• *Kategori:* {$finding->category->name}\n"
                    . "• *Temuan:* {$finding->finding}\n\n"
                    . "Terima kasih atas kerja sama dan tindak lanjut perbaikan toko Anda.\n"
                    . "_Sistem Audit (IAMS)_";

                self::send($auditee->phone, $msg);
            }
        }
    }

    /**
     * Notify Auditor when Coordinator reviews / adjusts Severity.
     */
    public static function notifySeverityReviewed(Finding $finding, string $oldSeverity): void
    {
        $finding->loadMissing(['audit.auditor', 'audit.store', 'severityReviewer']);

        $auditor  = $finding->audit->auditor ?? null;
        $store    = $finding->audit->store ?? null;
        $reviewer = $finding->severityReviewer->name ?? 'Koordinator Audit';

        if ($auditor && !empty($auditor->phone)) {
            $isAdjusted = $finding->severity !== $oldSeverity;
            $statusText = $isAdjusted ? "DISESUAIKAN (ADJUSTED)" : "DISETUJUI (APPROVED)";

            $msg = "⚖️ *REVIEW SEVERITY OLEH KOORDINATOR*\n\n"
                . "Halo *{$auditor->name}*,\n"
                . "Severity untuk temuan audit Anda telah direview oleh Koordinator (*{$reviewer}*):\n\n"
                . "• *No. Audit:* {$finding->audit->audit_number}\n"
                . "• *Toko:* {$store->name}\n"
                . "• *Temuan:* " . \Illuminate\Support\Str::limit($finding->finding, 70) . "\n"
                . "• *Severity Awal:* [{$oldSeverity}]\n"
                . "• *Severity Final:* *[{$finding->severity}]* ({$statusText})\n"
                . ($finding->severity_notes ? "• *Catatan Koordinator:* {$finding->severity_notes}\n" : "")
                . "• *Status Kunci:* 🔒 *Terkunci (Auditor tidak dapat mengubah lagi)*\n\n"
                . "_Sistem Audit (IAMS)_";

            self::send($auditor->phone, $msg);
        }
    }

    /**
     * Resolve active WhatsApp recipients for an Action Plan reminder:
     * - 'auditor'     : Assigned Auditor(s) on the audit.
     * - 'coordinator' : Active Coordinator(s) responsible for the audit / audit category.
     * - 'all'         : Assigned Auditor(s) + Active Coordinator(s).
     *
     * @return \Illuminate\Support\Collection<int, array{id: int, name: string, phone: string, role_label: string}>
     */
    public static function resolveActionPlanReminderRecipients(
        ActionPlan $actionPlan,
        string $recipientType = 'all'
    ): \Illuminate\Support\Collection {
        $actionPlan->loadMissing([
            'finding.audit.auditor',
            'finding.audit.auditors',
            'finding.audit.category',
        ]);

        $audit = $actionPlan->finding?->audit;
        if (!$audit) {
            return collect();
        }

        $candidates = collect();

        if (in_array($recipientType, ['all', 'auditor', 'auditee'], true)) {
            if ($audit->auditor) {
                $candidates->push(['user' => $audit->auditor, 'role_label' => 'Auditor']);
            }
            foreach ($audit->auditors as $member) {
                $candidates->push(['user' => $member, 'role_label' => 'Tim Auditor']);
            }
        }

        if (in_array($recipientType, ['all', 'coordinator', 'auditee'], true)) {
            foreach ($audit->resolveClosureCoordinators() as $coordinator) {
                $candidates->push(['user' => $coordinator, 'role_label' => 'Koordinator']);
            }
        }

        $seenPhones = [];
        $recipients = collect();

        foreach ($candidates as $entry) {
            /** @var User $user */
            $user = $entry['user'];
            if (isset($user->is_active) && !$user->is_active) {
                continue;
            }

            $rawPhone = trim((string) ($user->phone ?? ''));
            if ($rawPhone === '') {
                continue;
            }

            $normalized = preg_replace('/[^0-9]/', '', $rawPhone);
            if ($normalized === '' || isset($seenPhones[$normalized])) {
                continue;
            }

            $seenPhones[$normalized] = true;
            $recipients->push([
                'id'         => (int) $user->id,
                'name'       => (string) $user->name,
                'phone'      => $rawPhone,
                'role_label' => $entry['role_label'],
            ]);
        }

        return $recipients;
    }

    /**
     * Send Action Plan reminder via WhatsApp to assigned Auditor(s) & Coordinator(s)
     * with detailed delivery feedback.
     *
     * @return array{sent: int, attempted: int, recipients: array<int, string>, reason: ?string}
     */
    public static function sendActionPlanReminder(
        ActionPlan $actionPlan,
        string $type = 'UPCOMING',
        ?string $reminderCode = null,
        string $recipientType = 'all'
    ): array {
        $actionPlan->loadMissing([
            'finding.audit.store',
            'finding.audit.category',
            'finding.audit.auditor',
            'finding.audit.auditors',
            'finding.category',
        ]);

        $finding = $actionPlan->finding;
        $audit = $finding?->audit;
        if (!$finding || !$audit) {
            return [
                'sent'       => 0,
                'attempted'  => 0,
                'recipients' => [],
                'reason'     => 'Data temuan atau audit untuk Action Plan ini tidak ditemukan.',
            ];
        }

        if (empty(config('services.waghub.token')) || empty(config('services.waghub.url'))) {
            return [
                'sent'       => 0,
                'attempted'  => 0,
                'recipients' => [],
                'reason'     => 'Konfigurasi Gateway WhatsApp (WAGHUB_URL / WAGHUB_TOKEN) belum diatur.',
            ];
        }

        $recipients = self::resolveActionPlanReminderRecipients($actionPlan, $recipientType);
        if ($recipients->isEmpty()) {
            return [
                'sent'       => 0,
                'attempted'  => 0,
                'recipients' => [],
                'reason'     => 'Tidak ada nomor WhatsApp aktif pada Auditor maupun Koordinator kategori audit terkait.',
            ];
        }

        $storeName = $audit->store?->name ?? 'Unit Audit';
        $categoryName = $audit->category?->name ?? $finding->category?->name ?? '-';
        $severity = strtoupper((string) ($finding->severity ?: '-'));
        $deadlineStr = $actionPlan->deadline ? $actionPlan->deadline->format('d M Y') : 'Belum ditentukan';
        $daysUntil = $actionPlan->daysUntilDeadline();
        $findingSummary = \Illuminate\Support\Str::limit((string) ($finding->finding ?? '-'), 100);
        $planSummary = $actionPlan->action_plan
            ? \Illuminate\Support\Str::limit((string) $actionPlan->action_plan, 100)
            : 'Belum diisi';
        $picLabel = $actionPlan->pic ?: '-';
        $portalUrl = self::portalUrl();

        $countdownLabel = match (true) {
            $type === 'OVERDUE' && $daysUntil !== null && $daysUntil < 0 => 'TERLAMBAT ' . abs($daysUntil) . ' HARI',
            $type === 'OVERDUE'                                          => 'TERLAMBAT (OVERDUE)',
            $daysUntil === 0                                             => 'HARI H DEADLINE',
            $daysUntil !== null && $daysUntil > 0                        => 'H-' . $daysUntil . ' SEBELUM DEADLINE',
            $reminderCode !== null && $reminderCode !== ''               => $reminderCode,
            default                                                      => 'PENGINGAT DEADLINE',
        };

        $sentCount = 0;
        $sentNames = [];

        foreach ($recipients as $target) {
            if ($type === 'OVERDUE') {
                $msg = "🚨 *PERINGATAN ACTION PLAN OVERDUE*\n\n"
                    . "Halo *{$target['name']}*,\n"
                    . "Action Plan berikut *TELAH MELEWATI DEADLINE* ({$countdownLabel}):\n\n"
                    . "• *No. Audit:* {$audit->audit_number}\n"
                    . "• *Unit / Toko:* {$storeName}\n"
                    . "• *Kategori:* {$categoryName}\n"
                    . "• *Severity:* {$severity}\n"
                    . "• *Temuan:* {$findingSummary}\n"
                    . "• *Rencana Perbaikan:* {$planSummary}\n"
                    . "• *PIC:* {$picLabel}\n"
                    . "• *Deadline:* *{$deadlineStr}* ({$countdownLabel})\n\n"
                    . "Mohon segera ditindaklanjuti di portal IAMS:\n{$portalUrl}\n"
                    . "_Sistem Audit (IAMS)_";
            } elseif ($type === 'UNFILLED') {
                $msg = "⏰ *PENGINGAT: ACTION PLAN BELUM DIISI*\n\n"
                    . "Halo *{$target['name']}*,\n"
                    . "Terdapat temuan audit yang *BELUM MEMILIKI RENCANA PERBAIKAN (ACTION PLAN)*:\n\n"
                    . "• *No. Audit:* {$audit->audit_number}\n"
                    . "• *Unit / Toko:* {$storeName}\n"
                    . "• *Kategori:* {$categoryName}\n"
                    . "• *Severity:* {$severity}\n"
                    . "• *Temuan:* {$findingSummary}\n\n"
                    . "Mohon segera dilengkapi rencana perbaikan, PIC, dan target deadline di portal IAMS:\n{$portalUrl}\n"
                    . "_Sistem Audit (IAMS)_";
            } else {
                $msg = "⏰ *PENGINGAT DEADLINE ACTION PLAN ({$countdownLabel})*\n\n"
                    . "Halo *{$target['name']}*,\n"
                    . "Mengingatkan batas waktu penyelesaian Action Plan audit berikut:\n\n"
                    . "• *No. Audit:* {$audit->audit_number}\n"
                    . "• *Unit / Toko:* {$storeName}\n"
                    . "• *Kategori:* {$categoryName}\n"
                    . "• *Severity:* {$severity}\n"
                    . "• *Temuan:* {$findingSummary}\n"
                    . "• *Rencana Perbaikan:* {$planSummary}\n"
                    . "• *PIC:* {$picLabel}\n"
                    . "• *Target Deadline:* *{$deadlineStr}* ({$countdownLabel})\n\n"
                    . "Mohon pastikan tindak lanjut dan bukti perbaikan diselesaikan sebelum deadline.\n"
                    . "Portal IAMS: {$portalUrl}\n"
                    . "_Sistem Audit (IAMS)_";
            }

            if (self::send($target['phone'], $msg)) {
                $sentCount++;
                $sentNames[] = $target['name'];
            }
        }

        return [
            'sent'       => $sentCount,
            'attempted'  => $recipients->count(),
            'recipients' => $sentNames,
            'reason'     => $sentCount > 0
                ? null
                : 'Gagal mengirim pesan melalui Gateway WhatsApp WagHub. Periksa log aplikasi atau status perangkat WA.',
        ];
    }

    /**
     * Send Reminder to Auditor(s) & Coordinator(s) about Action Plan Deadlines / Follow-ups.
     */
    public static function notifyActionPlanReminder(
        ActionPlan $actionPlan,
        string $type = 'UPCOMING',
        ?string $reminderCode = null,
        string $recipientType = 'all'
    ): int {
        $result = self::sendActionPlanReminder($actionPlan, $type, $reminderCode, $recipientType);

        return $result['sent'];
    }

    /**
     * Send Reminder to Auditor & Store (H-1 before Audit date).
     */
    public static function notifyAuditH1Reminder(Audit $audit): int
    {
        $audit->loadMissing(['store.auditees', 'auditor']);
        $sentCount = 0;

        // 1. To Auditor
        if ($audit->auditor && !empty($audit->auditor->phone)) {
            $msg = "🔔 *PENGINGAT AUDIT BESOK HARI (H-1)*\n\n"
                . "Halo *{$audit->auditor->name}*,\n"
                . "Mengingatkan jadwal audit lapangan yang akan dilaksanakan *BESOK*:\n\n"
                . "• *No. Audit:* {$audit->audit_number}\n"
                . "• *Toko:* {$audit->store->name} ({$audit->store->code})\n"
                . "• *Tanggal:* {$audit->audit_date->format('d M Y')}\n\n"
                . "Harap siapkan perlengkapan audit dan berkas checklist.\n"
                . "_Sistem Audit (IAMS)_";

            if (self::send($audit->auditor->phone, $msg)) {
                $sentCount++;
            }
        }

        // 2. To Store Auditees
        if ($audit->store && $audit->store->auditees) {
            foreach ($audit->store->auditees as $auditee) {
                if (!empty($auditee->phone)) {
                    $msg = "🔔 *PENGINGAT AUDIT TOKO BESOK HARI (H-1)*\n\n"
                        . "Halo *{$auditee->name}* ({$audit->store->name}),\n"
                        . "Pemeriksaan audit toko Anda akan dilaksanakan *BESOK*:\n\n"
                        . "• *No. Audit:* {$audit->audit_number}\n"
                        . "• *Auditor:* {$audit->auditor->name}\n"
                        . "• *Tanggal:* {$audit->audit_date->format('d M Y')}\n\n"
                        . "Harap pastikan kesiapan personil toko dan dokumen terkait.\n"
                        . "_Sistem Audit (IAMS)_";

                    if (self::send($auditee->phone, $msg)) {
                        $sentCount++;
                    }
                }
            }
        }

        return $sentCount;
    }

    /**
     * Send Login OTP code to user's WhatsApp.
     */
    public static function sendLoginOtp(string $phone, string $otp, string $userName): bool
    {
        $msg = "*{$otp}* adalah kode OTP Anda untuk masuk ke Sistem Audit (IAMS).\n\n"
            . "Berlaku selama 5 menit. Jangan berikan kode ini kepada siapa pun demi keamanan akun Anda.";

        return self::send($phone, $msg, 'notification');
    }

    /**
     * Notify user that their account registration was approved by Admin.
     */
    public static function notifyAccountApproved(User $user, string $roleTitle): bool
    {
        if (empty($user->phone)) {
            return false;
        }

        $loginUrl = url('/login');

        $msg = "Halo {$user->name},\n\n"
            . "Pendaftaran akun Anda di Sistem Audit (IAMS) telah disetujui sebagai *{$roleTitle}*.\n\n"
            . "Silakan masuk ke sistem melalui tautan berikut:\n"
            . "{$loginUrl}";

        return self::send($user->phone, $msg, 'notification');
    }

    /**
     * Notify user that their account registration was rejected by Admin.
     */
    public static function notifyAccountRejected(User $user, ?string $reason = null): bool
    {
        if (empty($user->phone)) {
            return false;
        }

        $reasonText = $reason ? "\nAlasan: {$reason}\n" : "\n";

        $msg = "Halo {$user->name},\n\n"
            . "Pendaftaran akun Anda di Sistem Audit (IAMS) belum dapat disetujui.{$reasonText}\n"
            . "Silakan hubungi Administrator jika memerlukan bantuan lebih lanjut.";

        return self::send($user->phone, $msg, 'notification');
    }

    /**
     * Send WhatsApp notification when Admin adds a BAP revision note (with optional screenshot) for Coordinator.
     *
     * @return array{sent: bool, reason: ?string}
     */
    public static function sendBapRevisionTag(
        User $coordinator,
        \App\Models\BapNumber $bapNumber,
        string $note,
        ?string $senderName = null,
        bool $hasAttachment = false
    ): array {
        $rawPhone = trim((string) ($coordinator->phone ?? ''));
        if ($rawPhone === '') {
            return ['sent' => false, 'reason' => "Nomor WhatsApp {$coordinator->name} belum diisi."];
        }

        if (empty(config('services.waghub.token'))) {
            return ['sent' => false, 'reason' => 'Token gateway WhatsApp (WagHub) belum dikonfigurasi.'];
        }

        $bapNo = (string) ($bapNumber->formatted_bap_number ?: '-');
        $unit = $bapNumber->resolvedLocationLabel();
        $pic = (string) ($bapNumber->pic ?: '-');
        $bapUrl = url('/bap?search=' . urlencode($bapNo));

        $lines = [
            "Halo *{$coordinator->name}*,",
            '',
            'Ada *Catatan Perbaikan BAP* untuk Anda di IAMS:',
            "No. BAP : *{$bapNo}*",
            "Unit    : {$unit}",
            "PIC     : {$pic}",
            '',
            'Catatan Perbaikan:',
            trim($note),
        ];

        if ($hasAttachment) {
            $lines[] = '(Dilengkapi lampiran gambar/bukti di IAMS)';
        }

        $lines[] = '';
        $lines[] = 'Buka & lihat detail di IAMS:';
        $lines[] = $bapUrl;

        if ($senderName) {
            $lines[] = '';
            $lines[] = "Ditandai oleh: {$senderName}";
        }

        $ok = self::send($rawPhone, implode("\n", $lines), 'notification');

        return [
            'sent'   => $ok,
            'reason' => $ok ? null : "Gagal mengirim pesan WhatsApp ke {$coordinator->name}.",
        ];
    }
}

