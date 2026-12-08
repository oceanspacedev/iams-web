<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\AuditClosureRequest;
use App\Notifications\AuditClosureRequestedNotification;
use App\Notifications\AuditClosureResultNotification;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class AuditClosureRequestController extends Controller
{
    /**
     * Toggle Request Approval Closed for an audit (ON -> send IAMS + WA notif, OFF -> cancel pending request).
     */
    public function toggle(Request $request, Audit $audit): RedirectResponse
    {
        return DB::transaction(function () use ($request, $audit) {
            $audit = Audit::lockForUpdate()->findOrFail($audit->id);
            $this->authorize('view', $audit);

            if ($audit->status === 'CLOSED') {
                return back()->with('error', "Audit {$audit->audit_number} sudah berstatus Closed.");
            }

            $pending = $audit->closureRequests()->where('status', 'PENDING')->latest()->first();
            if ($pending) {
                $this->clearPendingNotifications($pending->id);
                $pending->delete();

                return back()->with('success', "Request approval Closed untuk {$audit->audit_number} dibatalkan.");
            }

            $coordinators = $audit->closureCoordinators()->get();
            if ($coordinators->isEmpty()) {
                return back()->with('error', 'Koordinator aktif belum terkonfirmasi di jadwal ini. Periksa anggota Tim Auditor, pilih koordinator yang bertugas, lalu simpan jadwal sebelum mengajukan penutupan.');
            }

            $closureRequest = $audit->closureRequests()->create([
                'requested_by' => $request->user()->id,
                'token' => Str::random(48),
                'status' => 'PENDING',
                'request_note' => $request->filled('request_note') ? trim((string) $request->input('request_note')) : null,
            ]);
            foreach ($coordinators as $coordinator) {
                $coordinator->notify(new AuditClosureRequestedNotification($closureRequest));
            }
            DB::afterCommit(function () use ($closureRequest, $coordinators) {
                try {
                    WhatsAppService::notifyClosureApprovalRequested($closureRequest, $coordinators);
                } catch (\Throwable $e) {
                    Log::warning('WhatsApp notifyClosureApprovalRequested failed: ' . $e->getMessage());
                }
            });

            return back()->with('success', 'Permintaan penutupan diajukan ke ' . $coordinators->pluck('name')->join(', ') . '.');
        });
    }

    /**
     * Mobile-first Landing Page for Coordinator to approve Closed audit directly from WA link.
     */
    public function showApprovalPage(Request $request, string $token): Response|HttpResponse
    {
        $closureRequest = AuditClosureRequest::where('token', $token)->firstOrFail();
        $audit = $closureRequest->audit()->firstOrFail();
        $authUser = $request->user();
        if (!$audit->closureCoordinators()->whereKey($authUser->id)->exists()) {
            return Inertia::render('AuditApproval/SwitchAccount', [
                'switchUrl' => route('audit-approval.switch-account', $token, false),
            ])->toResponse($request)->setStatusCode(403);
        }
        $audit->load(['store', 'category', 'auditor', 'auditors', 'findings.category', 'documents']);
        $closureRequest->load(['requester', 'reviewer']);

        if (Schema::hasTable('notifications')) {
            $authUser->unreadNotifications()
                ->where('type', AuditClosureRequestedNotification::class)
                ->where('data->closure_request_id', $closureRequest->id)
                ->update(['read_at' => now()]);
        }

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
            'authReviewer' => ['id' => $authUser->id, 'name' => $authUser->name],
        ]);
    }

    /**
     * Execute Closed approval on audit from mobile/web landing page.
     */
    public function approve(Request $request, string $token): RedirectResponse
    {
        return $this->decide($request, $token, 'APPROVED');
    }

    public function reject(Request $request, string $token): RedirectResponse
    {
        return $this->decide($request, $token, 'REJECTED');
    }

    private function decide(Request $request, string $token, string $decision): RedirectResponse
    {
        $submission = AuditClosureRequest::where('token', $token)->firstOrFail();

        return DB::transaction(function () use ($request, $submission, $decision, $token) {
            $audit = Audit::lockForUpdate()->findOrFail($submission->audit_id);
            $reviewer = $request->user();
            abort_unless($audit->closureCoordinators()->whereKey($reviewer->id)->exists(), 403);
            $closureRequest = AuditClosureRequest::lockForUpdate()->findOrFail($submission->id);
            $redirect = redirect()->route('audit-approval.show', $token);
            if ($closureRequest->status !== 'PENDING') {
                return $redirect->with('message', 'Pengajuan approval ini sudah diproses sebelumnya.');
            }

            $validated = $request->validate(['review_note' => ['nullable', 'string', 'max:1000']]);
            $closureRequest->update([
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $validated['review_note'] ?? null,
            ]);
            if ($decision === 'APPROVED') {
                $audit->update(['status' => 'CLOSED']);
            }

            $this->clearPendingNotifications($closureRequest->id);
            $closureRequest->requester?->notify(new AuditClosureResultNotification($closureRequest));
            DB::afterCommit(function () use ($closureRequest) {
                try {
                    WhatsAppService::notifyClosureApprovalResult($closureRequest);
                } catch (\Throwable $e) {
                    Log::warning('WhatsApp notifyClosureApprovalResult failed: ' . $e->getMessage());
                }
            });

            return $redirect->with('success', $decision === 'APPROVED'
                ? "Penutupan audit {$audit->audit_number} disetujui."
                : "Pengajuan untuk {$audit->audit_number} dikembalikan ke auditor.");
        });
    }

    private function clearPendingNotifications(int $closureRequestId): void
    {
        if (!Schema::hasTable('notifications')) {
            return;
        }

        DB::table('notifications')
            ->whereNull('read_at')
            ->where('type', AuditClosureRequestedNotification::class)
            ->where('data->closure_request_id', $closureRequestId)
            ->update(['read_at' => now()]);
    }
}
