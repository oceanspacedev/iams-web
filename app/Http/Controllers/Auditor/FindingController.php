<?php

namespace App\Http\Controllers\Auditor;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\Finding;
use App\Models\FindingFollowUp;
use App\Models\Sop;
use App\Models\Store;
use App\Services\FindingBatchSaveService;
use App\Services\FindingRecapExcelService;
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
        $userId = (int) $user->id;
        $monitoredCatIds = $user->monitoredCategoryIds();

        $findings = Finding::with(['audit.store', 'audit.category', 'audit.auditor', 'category', 'actionPlan'])
            ->visibleToUser($user)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn ($f) => [
                'id'              => $f->id,
                'audit_id'        => $f->audit_id,
                'audit_number'    => $f->audit?->audit_number ?? '—',
                'store'           => $f->audit?->store?->name ?? '—',
                'store_id'        => $f->audit?->store_id,
                'period'          => $f->audit?->audit_date?->format('Y-m'),
                'auditor'         => $f->audit?->auditor?->name ?? 'Belum ditugaskan',
                'category'        => $f->audit?->category?->name ?? $f->category?->name ?? '—',
                'finding_topic'   => $f->finding_topic,
                'audit_type'      => $f->audit?->audit_type,
                'finding'         => $f->finding,
                'loss_amount'     => $f->loss_amount,
                'surplus_amount'  => $f->surplus_amount,
                'severity'        => $f->severity,
                'status'          => $f->status,
                'has_action_plan' => (bool) $f->actionPlan?->action_plan,
                'action_plan_pic' => $f->actionPlan?->pic,
                'action_plan_due' => $f->actionPlan?->deadline?->format('d M Y'),
                'created_at'      => $f->created_at?->format('d M Y') ?? '—',
            ]);

        $audits = Audit::forAuditor($userId)
            ->with(['store:id,code,name', 'category:id,name'])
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

        $stores = Store::whereIn('id', Audit::forAuditor($userId)->select('store_id'))
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
        $storeIds = $findings->pluck('store_id')->filter()->unique()->values();
        $stores = $storeIds->isNotEmpty()
            ? Store::whereIn('id', $storeIds)->orderBy('name')->get(['id', 'code', 'name'])
            : collect();

        return Inertia::render('Auditor/Findings/Index', [
            'findings'           => $findings,
            'audits'             => $audits,
            'categories'         => AuditCategory::active()->get(['id', 'name']),
            'stores'             => $stores,
            'periods'            => FindingRecapExcelService::availablePeriods(),
            'monitoringCategory' => $user->hasCategoryScopedFindings()
                ? $user->monitoredCategoryLabel()
                : 'Semua Kategori',
            'categoryScoped'     => $user->hasCategoryScopedFindings(),
        ]);
    }

    /**
     * Excel rekap temuan untuk level staff (terfilter sesuai visibilitas & filter aktif).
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
        $this->authorize('view', $audit);

        return Inertia::render('Auditor/Findings/Create', $batchService->createProps($audit));
    }

    public function storeBatch(Request $request, Audit $audit, FindingBatchSaveService $batchService): RedirectResponse
    {
        $this->authorize('view', $audit);
        $this->authorize('create', Finding::class);

        $result = $batchService->handleBatchStore($request, $audit, $request->user());

        return redirect()->route('auditor.audits.show', $audit)
            ->with('success', "Checklist temuan berhasil disimpan ({$result['created']} baru, {$result['updated']} diperbarui).");
    }

    public function store(Request $request, Audit $audit): RedirectResponse
    {
        $this->authorize('view', $audit);
        $this->authorize('create', Finding::class);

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

        // Create empty ActionPlan record
        $finding->actionPlan()->create([
            'status' => 'OPEN',
        ]);

        // Create empty FindingFollowUp record
        $finding->followUp()->create([]);
        $audit->recordActingAuditor($request->user());

        try {
            \App\Services\WhatsAppService::notifyFindingCreated($finding);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('WhatsApp notifyFindingCreated failed: ' . $e->getMessage());
        }

        return redirect()->route('auditor.audits.show', $audit)
            ->with('success', 'Data saved! Temuan (Finding) baru berhasil disimpan.');
    }

    public function destroy(Request $request, Finding $finding): RedirectResponse
    {
        $this->authorize('delete', $finding);

        $audit = $finding->audit;
        $finding->delete();

        return redirect()->route('auditor.audits.show', $audit)
            ->with('success', 'Temuan (Finding) berhasil dihapus.');
    }

    public function show(Request $request, Finding $finding): Response
    {
        $this->authorize('view', $finding);

        $finding->load([
            'audit.store',
            'audit.documents',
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

        return Inertia::render('Auditor/Findings/Show', [
            'finding' => [
                'id'                   => $finding->id,
                'audit'                => [
                    'id'              => $finding->audit->id,
                    'audit_number'    => $finding->audit->audit_number,
                    'audit_type'      => $finding->audit->audit_type,
                    'status'          => $finding->audit->status,
                    'documents_count' => $docsCount,
                    'has_documents'   => $docsCount > 0,
                ],
                'has_documents'        => $hasDocs,
                'documents_count'      => $docsCount,
                'has_action_plan'      => $hasActionPlan,
                'can_manage'           => $request->user()->can('update', $finding),
                'store'                => $finding->audit->store->only(['name', 'code']),
                'category'             => $finding->category?->name ?? '—',
                'category'             => $finding->audit?->category?->name ?? $finding->category?->name ?? '—',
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
                    'can_verify'          => $e->isPending(),
                ]),
            ],
        ]);
    }

    public function edit(Request $request, Finding $finding): Response
    {
        $this->authorize('update', $finding);

        return Inertia::render('Auditor/Findings/Edit', [
            'finding'    => $finding->load(['audit.store', 'audit.category', 'category', 'sop']),
            'categories' => AuditCategory::active()->orderBy('name')->get(['id', 'name', 'audit_types', 'finding_topics']),
            'sops'       => Sop::active()->get(['id', 'code', 'title']),
        ]);
    }

    public function update(Request $request, Finding $finding): RedirectResponse
    {
        $this->authorize('update', $finding);

        $rules = [
            'category_id'     => 'required|exists:audit_categories,id',
            'finding_topic'   => 'nullable|string|max:150',
            'sop_id'          => 'nullable|exists:sops,id',
            'finding'         => 'required|string',
            'loss_amount'     => 'nullable|numeric|min:0',
            'surplus_amount'  => 'nullable|numeric|min:0',
            'auditor_opinion' => 'nullable|string',
            'recommendation'  => 'required|string',
        ];

        // Only validate severity if it has not been locked by Coordinator
        if (!$finding->is_severity_locked) {
            $rules['severity'] = Finding::VALIDATION_RULE_SEVERITY;
        }

        $validated = $request->validate($rules);
        $validated['finding_topic'] = filled($validated['finding_topic'] ?? null)
            ? trim($validated['finding_topic'])
            : null;

        // Prevent modifying severity if locked
        if ($finding->is_severity_locked) {
            unset($validated['severity']);
        }

        $finding->update($validated);

        return redirect()->route('auditor.findings.show', $finding)
            ->with('success', 'Finding berhasil diperbarui.');
    }

    public function updateActionPlan(Request $request, Finding $finding): RedirectResponse
    {
        $this->authorize('update', $finding);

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

        return redirect()->route('auditor.findings.show', $finding)
            ->with('success', 'Data saved! Komitmen tindak lanjut toko berhasil disimpan.');
    }

    public function storeEvidence(Request $request, Finding $finding): RedirectResponse
    {
        $this->authorize('update', $finding);

        $validated = $request->validate([
            'description' => 'required|string|max:255',
            'file'        => 'required|file|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx|max:10240',
        ]);

        $disk = config('filesystems.default');
        $path = $request->file('file')->store('evidences', $disk);

        $finding->evidences()->create([
            'uploaded_by'         => $request->user()->id,
            'file'                => $path,
            'description'         => $validated['description'],
            'verification_status' => 'APPROVED',
            'verified_by'         => $request->user()->id,
            'verified_at'         => now(),
        ]);

        return redirect()->route('auditor.findings.show', $finding)
            ->with('success', 'Data saved! Bukti tindak lanjut berhasil diunggah.');
    }
}
