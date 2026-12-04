<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\AuditClosureRequest;
use App\Models\User;
use App\Notifications\AuditClosureRequestedNotification;
use App\Notifications\AuditClosureResultNotification;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AuditClosureRequestController extends Controller
{
    /**
     * Toggle Request Approval Closed for an audit (ON -> send IAMS + WA notif, OFF -> cancel pending request).
     */
    public function toggle(Request $request, Audit $audit): RedirectResponse
    {
        $user = $request->user();
        $this->authorize('view', $audit);

        if ($audit->status === 'CLOSED') {
            return back()->with('error', "Audit {$audit->audit_number} sudah berstatus Closed.");
        }

        $pending = $audit->closureRequests()->where('status', 'PENDING')->latest()->first();

        if ($pending) {
            $pending->delete();
            $this->clearPendingNotifications($pending->id);

            return back()->with('success', "Request approval Closed untuk {$audit->audit_number} dibatalkan.");
        }

        if ($audit->auditor_id === null && !$audit->auditors()->exists()) {
            $audit->recordActingAuditor($user);
        }

        $closureRequest = AuditClosureRequest::create([
            'audit_id'     => $audit->id,
            'requested_by' => $user->id,
            'token'        => Str::random(48),
            'status'       => 'PENDING',
            'request_note' => filled($request->input('request_note')) ? trim((string) $request->input('request_note')) : null,
        ]);

        AuditClosureRequestedNotification::dispatchToCoordinators($closureRequest);

        try {
            WhatsAppService::notifyClosureApprovalRequested($closureRequest);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('WhatsApp notifyClosureApprovalRequested failed: ' . $e->getMessage());
        }

        return back()->with('success', "Request approval terkirim ke Koordinator (Notifikasi IAMS & WhatsApp).");
    }

    /**
     * Mobile-first Landing Page for Coordinator to approve Closed audit directly from WA link.
     */
    public function showApprovalPage(Request $request, string $token): Response
    {
        $closureRequest = AuditClosureRequest::with([
            'audit.store',
            'audit.category',
            'audit.auditor',
            'audit.auditors',
            'audit.findings.category',
            'audit.documents',
            'requester',
            'reviewer',
        ])->where('token', $token)->firstOrFail();

        $audit = $closureRequest->audit;
        $authUser = $request->user();

        if ($authUser && Schema::hasTable('notifications')) {
            $authUser->unreadNotifications()
                ->where('data', 'like', '%"closure_request_id":' . $closureRequest->id . '%')
                ->update(['read_at' => now()]);
        }

        $coordinators = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['coordinator', 'admin', 'chief']))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $findings = $audit->findings ?? collect();
        $teamNames = collect([$audit->auditor?->name])
            ->merge($audit->auditors?->pluck('name') ?? [])
            ->filter()
            ->unique()
            ->values()
            ->all();

        return Inertia::render('AuditApproval/Show', [
            'closureRequest' => [
                'id'             => $closureRequest->id,
                'token'          => $closureRequest->token,
                'status'         => $closureRequest->status,
                'request_note'   => $closureRequest->request_note,
                'review_note'    => $closureRequest->review_note,
                'requested_at'   => $closureRequest->created_at?->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB',
                'requester_name' => $closureRequest->requester?->name ?? 'Staff Audit',
                'reviewed_at'    => $closureRequest->reviewed_at?->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ($closureRequest->reviewed_at ? ' WIB' : ''),
                'reviewer_name'  => $closureRequest->reviewer?->name,
            ],
            'audit' => [
                'id'              => $audit->id,
                'audit_number'    => $audit->audit_number,
                'title'           => $audit->title,
                'category'        => $audit->category?->name ?? '—',
                'audit_type'      => $audit->audit_type,
                'audit_date'      => $audit->audit_date?->format('d M Y') ?? '—',
                'store_name'      => $audit->store?->name ?? '—',
                'store_code'      => $audit->store?->code ?? '',
                'business_entity' => $audit->store?->business_entity ?? '',
                'status'          => $audit->status,
                'auditor_names'   => $teamNames,
                'documents_count' => $audit->documents?->count() ?? 0,
                'findings_count'  => $findings->count(),
                'open_count'      => $findings->where('status', '!=', 'CLOSED')->count(),
                'closed_count'    => $findings->where('status', 'CLOSED')->count(),
                'total_nbh'       => (float) $findings->sum('loss_amount'),
                'total_nbl'       => (float) $findings->sum('surplus_amount'),
                'findings'        => $findings->take(15)->map(fn ($f) => [
                    'id'       => $f->id,
                    'category' => $f->category?->name ?? '—',
                    'finding'  => $f->finding,
                    'severity' => $f->severity,
                    'status'   => $f->status,
                    'nbh'      => (float) ($f->loss_amount ?? 0),
                    'nbl'      => (float) ($f->surplus_amount ?? 0),
                ])->values(),
            ],
            'coordinators' => $coordinators,
            'authReviewer' => $authUser ? ['id' => $authUser->id, 'name' => $authUser->name] : null,
        ]);
    }

    /**
     * Execute Closed approval on audit from mobile/web landing page.
     */
    public function approve(Request $request, string $token): RedirectResponse
    {
        $closureRequest = AuditClosureRequest::with(['audit', 'requester'])
            ->where('token', $token)
            ->firstOrFail();

        if ($closureRequest->status !== 'PENDING') {
            return redirect()
                ->route('audit-approval.show', $token)
                ->with('message', 'Pengajuan approval ini sudah diproses sebelumnya.');
        }

        $validated = $request->validate([
            'reviewer_id' => ['nullable', 'exists:users,id'],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $reviewerId = $request->user()?->id
            ?? (!empty($validated['reviewer_id']) ? (int) $validated['reviewer_id'] : null)
            ?? User::whereHas('roles', fn ($q) => $q->where('name', 'coordinator'))->where('is_active', true)->value('id');

        $closureRequest->update([
            'status'      => 'APPROVED',
            'reviewed_by' => $reviewerId,
            'reviewed_at' => now(),
            'review_note' => filled($validated['review_note'] ?? null) ? trim((string) $validated['review_note']) : null,
        ]);

        if ($closureRequest->audit) {
            $closureRequest->audit->update(['status' => 'CLOSED']);
        }

        $this->clearPendingNotifications($closureRequest->id);

        if ($closureRequest->requester) {
            $closureRequest->requester->notify(new AuditClosureResultNotification($closureRequest));
        }

        try {
            WhatsAppService::notifyClosureApprovalResult($closureRequest);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('WhatsApp notifyClosureApprovalResult failed: ' . $e->getMessage());
        }

        return redirect()
            ->route('audit-approval.show', $token)
            ->with('success', "Audit {$closureRequest->audit?->audit_number} berhasil di-approve menjadi CLOSED.");
    }

    /**
     * Reject / return closure request back to staff auditor.
     */
    public function reject(Request $request, string $token): RedirectResponse
    {
        $closureRequest = AuditClosureRequest::with(['audit', 'requester'])
            ->where('token', $token)
            ->firstOrFail();

        if ($closureRequest->status !== 'PENDING') {
            return redirect()
                ->route('audit-approval.show', $token)
                ->with('message', 'Pengajuan approval ini sudah diproses sebelumnya.');
        }

        $validated = $request->validate([
            'reviewer_id' => ['nullable', 'exists:users,id'],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $reviewerId = $request->user()?->id
            ?? (!empty($validated['reviewer_id']) ? (int) $validated['reviewer_id'] : null)
            ?? User::whereHas('roles', fn ($q) => $q->where('name', 'coordinator'))->where('is_active', true)->value('id');

        $closureRequest->update([
            'status'      => 'REJECTED',
            'reviewed_by' => $reviewerId,
            'reviewed_at' => now(),
            'review_note' => filled($validated['review_note'] ?? null) ? trim((string) $validated['review_note']) : null,
        ]);

        $this->clearPendingNotifications($closureRequest->id);

        if ($closureRequest->requester) {
            $closureRequest->requester->notify(new AuditClosureResultNotification($closureRequest));
        }

        try {
            WhatsAppService::notifyClosureApprovalResult($closureRequest);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('WhatsApp notifyClosureApprovalResult failed: ' . $e->getMessage());
        }

        return redirect()
            ->route('audit-approval.show', $token)
            ->with('success', "Pengajuan untuk {$closureRequest->audit?->audit_number} dikembalikan ke auditor.");
    }

    private function clearPendingNotifications(int $closureRequestId): void
    {
        if (!Schema::hasTable('notifications')) {
            return;
        }

        \Illuminate\Support\Facades\DB::table('notifications')
            ->whereNull('read_at')
            ->where('data', 'like', '%"closure_request_id":' . $closureRequestId . '%')
            ->update(['read_at' => now()]);
    }
}
