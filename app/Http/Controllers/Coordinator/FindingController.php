<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\Finding;
use App\Models\Sop;
use App\Models\Store;
use App\Services\FindingBatchSaveService;
use App\Services\FindingRecapExcelService;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FindingController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $monitoredCatIds = $user->monitoredCategoryIds();

        $findings = Finding::with(['audit.store', 'audit.category', 'audit.auditor', 'category', 'severityReviewer'])
            ->visibleToUser($user)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn ($f) => [
                'id'                   => $f->id,
                'audit_id'             => $f->audit_id,
                'audit_number'         => $f->audit?->audit_number ?? '—',
                'store'                => $f->audit?->store?->name ?? '—',
                'store_id'             => $f->audit?->store_id,
                'period'               => $f->audit?->audit_date?->format('Y-m'),
                'auditor'              => $f->audit?->auditor?->name ?? '—',
                'category'             => $f->audit?->category?->name ?? $f->category?->name ?? '—',
                'finding_topic'        => $f->finding_topic,
                'audit_type'           => $f->audit?->audit_type,
                'finding'              => $f->finding,
                'loss_amount'          => $f->loss_amount,
                'surplus_amount'       => $f->surplus_amount,
                'severity'             => $f->severity,
                'severity_status'      => $f->severity_status,
                'is_severity_locked'   => $f->is_severity_locked,
                'severity_reviewed_by' => $f->severityReviewer?->name,
                'status'               => $f->status,
                'created_at'           => $f->created_at->format('d M Y'),
            ]);

        $audits = Audit::with(['store:id,code,name', 'category:id,name'])
            ->when(!empty($monitoredCatIds), fn ($q) => $q->whereIn('category_id', $monitoredCatIds))
            ->orderBy('id', 'desc')
            ->get(['id', 'audit_number', 'store_id', 'category_id', 'audit_date', 'status'])
            ->map(fn ($a) => [
                'id'           => $a->id,
                'audit_number' => $a->audit_number,
                'store'        => $a->store?->name ?? '—',
                'store_code'   => $a->store?->code ?? '',
                'category'     => $a->category?->name ?? '—',
                'audit_date'   => $a->audit_date?->format('d M Y') ?? '—',
            ]);

        return Inertia::render('Coordinator/Findings/Index', [
            'findings'   => $findings,
            'audits'     => $audits,
            'categories' => AuditCategory::active()->get(['id', 'name']),
            'stores'     => Store::orderBy('name')->get(['id', 'code', 'name']),
            'periods'    => FindingRecapExcelService::availablePeriods(),
            'monitoringCategory' => $user->hasCategoryScopedFindings()
                ? $user->monitoredCategoryLabel()
                : 'Semua Kategori',
            'categoryScoped'     => $user->hasCategoryScopedFindings(),
        ]);
    }

    /**
     * Excel rekap temuan (format rekap operasional), sesuai filter aktif.
     */
    public function export(Request $request, FindingRecapExcelService $excel): BinaryFileResponse
    {
        $validated = $request->validate([
            'store_id' => ['nullable', 'integer', 'exists:stores,id'],
            'period'   => ['nullable', 'date_format:Y-m'],
            'status'   => ['nullable', 'string', 'max:200'],
            'severity' => ['nullable', 'string', 'max:40'],
            'category' => ['nullable', 'string', 'max:150'],
            'search'   => ['nullable', 'string', 'max:200'],
        ]);

        return $excel->findings(
            isset($validated['store_id']) ? (int) $validated['store_id'] : null,
            $validated['period'] ?? null,
            $request->user(),
            [
                'status'   => $validated['status'] ?? null,
                'severity' => $validated['severity'] ?? null,
                'category' => $validated['category'] ?? null,
                'search'   => $validated['search'] ?? null,
            ],
        );
    }

    public function create(Request $request, Audit $audit, FindingBatchSaveService $batchService): Response
    {
        if (!$request->user()?->hasAnyRole(['admin', 'chief', 'asmen', 'coordinator'])) {
            $this->authorize('view', $audit);
        }

        return Inertia::render('Auditor/Findings/Create', $batchService->createProps($audit, 'coordinator.'));
    }

    public function storeBatch(Request $request, Audit $audit, FindingBatchSaveService $batchService): RedirectResponse
    {
        if (!$request->user()?->hasAnyRole(['admin', 'chief', 'asmen', 'coordinator'])) {
            $this->authorize('view', $audit);
        }

        $result = $batchService->handleBatchStore($request, $audit, $request->user());

        return redirect()->route('coordinator.audits.show', $audit)
            ->with('success', "Checklist temuan berhasil disimpan ({$result['created']} baru, {$result['updated']} diperbarui).");
    }

    public function store(Request $request, Audit $audit): RedirectResponse
    {
        if (!$request->user()?->hasAnyRole(['admin', 'chief', 'asmen', 'coordinator'])) {
            $this->authorize('view', $audit);
        }

        $validated = $request->validate([
            'category_id'     => 'required|exists:audit_categories,id',
            'finding_topic'   => 'nullable|string|max:150',
            'sop_id'          => 'nullable|exists:sops,id',
            'finding'         => 'required|string',
            'loss_amount'     => 'nullable|numeric|min:0',
            'surplus_amount'  => 'nullable|numeric|min:0',
            'auditor_opinion' => 'nullable|string',
            'recommendation'  => 'required|string',
            'severity'        => Finding::VALIDATION_RULE_SEVERITY,
        ]);

        $validated['finding_topic'] = filled($validated['finding_topic'] ?? null)
            ? trim($validated['finding_topic'])
            : null;

        $finding = $audit->findings()->create([
            ...$validated,
            'status' => Finding::STATUS_OPEN,
        ]);

        $finding->actionPlan()->create([
            'status' => 'OPEN',
        ]);

        $finding->followUp()->create([]);
        $audit->recordActingAuditor($request->user());

        try {
            WhatsAppService::notifyFindingCreated($finding);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('WhatsApp notifyFindingCreated failed: ' . $e->getMessage());
        }

        return redirect()->route('coordinator.audits.show', $audit)
            ->with('success', 'Data saved! Temuan (Finding) baru berhasil disimpan.');
    }

    public function updateActionPlan(Request $request, Finding $finding): RedirectResponse
    {
        $validated = $request->validate([
            'action_plan' => 'required|string',
            'pic'         => 'nullable|string|max:100',
            'deadline'    => 'nullable|date',
            'notes'       => 'nullable|string',
        ]);

        $finding->actionPlan()->updateOrCreate(
            ['finding_id' => $finding->id],
            [
                'action_plan' => $validated['action_plan'],
                'pic'         => $validated['pic'] ?? null,
                'deadline'    => $validated['deadline'] ?? null,
                'response'    => $validated['notes'] ?? null,
                'status'      => 'IN_PROGRESS',
            ]
        );

        if ($finding->status === Finding::STATUS_OPEN) {
            $finding->update(['status' => Finding::STATUS_IN_PROGRESS]);
        }

        return redirect()->route('coordinator.findings.show', $finding)
            ->with('success', 'Data saved! Komitmen tindak lanjut toko berhasil disimpan.');
    }

    public function destroy(Request $request, Finding $finding): RedirectResponse
    {
        $this->authorize('delete', $finding);

        $audit = $finding->audit;
        $finding->delete();

        if ($audit) {
            return redirect()->route('coordinator.audits.show', $audit)
                ->with('success', 'Temuan (Finding) berhasil dihapus.');
        }

        return redirect()->route('coordinator.findings.index')
            ->with('success', 'Temuan (Finding) berhasil dihapus.');
    }

    public function show(Request $request, Finding $finding): Response
    {
        $this->authorize('view', $finding);

        $finding->load([
            'audit.store',
            'audit.documents',
            'audit.auditor',
            'category',
            'sop',
            'severityReviewer',
            'actionPlan',
            'followUp',
            'evidences.uploader',
            'evidences.verifier',
        ]);

        $docsCount = $finding->audit?->documents?->count() ?? 0;
        $hasDocs = $docsCount > 0 || $finding->evidences->isNotEmpty();
        $hasActionPlan = !empty($finding->actionPlan?->action_plan);

        return Inertia::render('Coordinator/Findings/Show', [
            'finding' => [
                'id'                   => $finding->id,
                'audit'                => array_merge(
                    $finding->audit?->only(['id', 'audit_number', 'audit_type', 'status', 'audit_date']) ?? [],
                    ['documents_count' => $docsCount, 'has_documents' => $docsCount > 0]
                ),
                'has_documents'        => $hasDocs,
                'documents_count'      => $docsCount,
                'has_action_plan'      => $hasActionPlan,
                'store'                => $finding->audit?->store?->only(['name', 'code', 'area']) ?? [],
                'auditor'              => $finding->audit?->auditor?->only(['name', 'email', 'phone']) ?? [],
                'category'             => $finding->category?->name ?? '—',
                'finding_topic'        => $finding->finding_topic,
                'sop'                  => $finding->sop?->only(['code', 'title']),
                'finding'              => $finding->finding,
                'loss_amount'          => $finding->loss_amount,
                'surplus_amount'       => $finding->surplus_amount,
                'severity'             => $finding->severity,
                'severity_status'      => $finding->severity_status,
                'severity_reviewed_by' => $finding->severityReviewer?->name,
                'severity_reviewed_at' => $finding->severity_reviewed_at?->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ($finding->severity_reviewed_at ? ' WIB' : ''),
                'severity_notes'       => $finding->severity_notes,
                'is_severity_locked'   => $finding->is_severity_locked,
                'status'               => $finding->status,
                'auditor_opinion'      => $finding->auditor_opinion,
                'recommendation'       => $finding->recommendation,
                'action_plan'          => $finding->actionPlan,
                'follow_up'            => $finding->followUp,
                'evidences'            => $finding->evidences->map(fn ($e) => [
                    'id'                  => $e->id,
                    'description'         => $e->description,
                    'verification_status' => $e->verification_status,
                    'rejection_reason'    => $e->rejection_reason,
                    'uploaded_by'         => $e->uploader->name,
                    'verified_by'         => $e->verifier?->name,
                    'uploaded_at'         => $e->created_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB',
                    'file_url'            => $e->file_url,
                ]),
                'can_close' => $finding->isCloseable() && (bool) $request->user()?->can('close', $finding),
            ],
        ]);
    }

    public function close(Request $request, Finding $finding): RedirectResponse
    {
        $this->authorize('close', $finding);

        $finding->update(['status' => Finding::STATUS_CLOSED]);

        // Update action plan status
        $finding->actionPlan?->update(['status' => 'COMPLETED']);

        WhatsAppService::notifyFindingClosed($finding);

        return redirect()->route('coordinator.findings.show', $finding)
            ->with('success', 'Data tersimpan! Temuan audit resmi ditutup (CLOSED).');
    }

    public function updateRecommendation(Request $request, Finding $finding): RedirectResponse
    {
        $this->authorize('update', $finding);

        $validated = $request->validate([
            'recommendation' => 'required|string|max:2000',
        ]);

        $finding->update([
            'recommendation' => $validated['recommendation'],
        ]);

        return back()->with('success', 'Rekomendasi perbaikan temuan audit berhasil diperbarui.');
    }

    public function reviewSeverity(Request $request, Finding $finding): RedirectResponse
    {
        $this->authorize('update', $finding);

        $validated = $request->validate([
            'severity'       => Finding::VALIDATION_RULE_SEVERITY,
            'severity_notes' => 'nullable|string|max:500',
            'recommendation' => 'nullable|string|max:2000',
        ]);

        $oldSeverity = $finding->severity;
        $isAdjusted  = $oldSeverity !== $validated['severity'];

        $updateData = [
            'severity'             => $validated['severity'],
            'severity_status'      => $isAdjusted ? 'ADJUSTED' : 'APPROVED',
            'severity_reviewed_by' => $request->user()->id,
            'severity_reviewed_at' => now(),
            'severity_notes'       => $validated['severity_notes'] ?? null,
            'is_severity_locked'   => true,
        ];

        if (array_key_exists('recommendation', $validated) && $validated['recommendation'] !== null) {
            $updateData['recommendation'] = $validated['recommendation'];
        }

        $finding->update($updateData);

        WhatsAppService::notifySeverityReviewed($finding, $oldSeverity);

        return back()->with('success', 'Severity & Rekomendasi berhasil disimpan. Notifikasi WhatsApp telah dikirim ke Auditor.');
    }
}
