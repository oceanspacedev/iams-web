<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\AuditChecklist;
use App\Models\BusinessEntity;
use App\Models\ChecklistTemplate;
use App\Models\Store;
use App\Models\User;
use App\Services\AuditChecklistExcelExportService;
use App\Services\AuditChecklistPdfExportService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AuditChecklistController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'search'          => trim((string) $request->input('search', '')),
            'template_id'     => trim((string) $request->input('template_id', '')),
            'store_id'        => trim((string) $request->input('store_id', '')),
            'business_entity' => trim((string) $request->input('business_entity', '')),
            'period'          => trim((string) $request->input('period', '')),
            'status'          => trim((string) $request->input('status', '')),
        ];

        $query = AuditChecklist::query()
            ->with(['audit:id,audit_number', 'creator:id,name'])
            ->orderByDesc('check_date')
            ->orderByDesc('id');

        if ($filters['search'] !== '') {
            $term = '%' . $filters['search'] . '%';
            $query->where(function ($q) use ($term) {
                $q->where('checklist_number', 'like', $term)
                    ->orWhere('template_name', 'like', $term)
                    ->orWhere('store_name', 'like', $term)
                    ->orWhere('store_code', 'like', $term)
                    ->orWhere('business_entity', 'like', $term)
                    ->orWhere('audit_mode', 'like', $term)
                    ->orWhere('auditor_name', 'like', $term)
                    ->orWhere('auditee_pic', 'like', $term);
            });
        }

        if ($filters['template_id'] !== '') {
            $query->where('checklist_template_id', (int) $filters['template_id']);
        }

        if ($filters['store_id'] !== '') {
            $query->where('store_id', (int) $filters['store_id']);
        }

        if ($filters['business_entity'] !== '') {
            $matchedEntity = BusinessEntity::resolveForStore($filters['business_entity'])->first();
            $query->where(function ($q) use ($filters, $matchedEntity) {
                $q->where('business_entity', 'like', '%' . $filters['business_entity'] . '%');
                if ($matchedEntity) {
                    $q->orWhere('business_entity_id', $matchedEntity->id)
                        ->orWhere('business_entity', 'like', '%' . $matchedEntity->name . '%')
                        ->orWhere('business_entity', 'like', '%' . $matchedEntity->letterheadName() . '%');
                }
            });
        }

        if (preg_match('/^\d{4}-\d{2}$/', $filters['period'])) {
            [$year, $month] = explode('-', $filters['period']);
            $query->whereYear('check_date', (int) $year)
                ->whereMonth('check_date', (int) $month);
        }

        if (in_array($filters['status'], [AuditChecklist::STATUS_DRAFT, AuditChecklist::STATUS_COMPLETED], true)) {
            $query->where('status', $filters['status']);
        }

        $records = $query->get();

        $completedRecords = $records->where('status', AuditChecklist::STATUS_COMPLETED);
        $avgCompliance = $completedRecords->count() > 0
            ? round((float) $completedRecords->avg('compliance_score'), 1)
            : 0.0;

        $summary = [
            'total'          => $records->count(),
            'completed'      => $completedRecords->count(),
            'draft'          => $records->where('status', AuditChecklist::STATUS_DRAFT)->count(),
            'avg_compliance' => $avgCompliance,
        ];

        $templates = ChecklistTemplate::active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'store_type_code']);

        $stores = Store::active()
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        $businessEntities = BusinessEntity::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (BusinessEntity $e) => [
                'id'          => $e->id,
                'name'        => $e->name,
                'legal_name'  => $e->letterheadName(),
                'letter_code' => $e->letterCode(),
            ])
            ->values();

        $dbPeriods = AuditChecklist::query()
            ->whereNotNull('check_date')
            ->distinct()
            ->pluck('check_date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m'))
            ->filter();

        // Fallback/recent 6 months so filter & export modal always have crisp choices
        $recentPeriods = collect(range(0, 5))
            ->map(fn (int $i) => Carbon::now()->startOfMonth()->subMonths($i)->format('Y-m'));

        $periodOptions = $dbPeriods
            ->merge($recentPeriods)
            ->unique()
            ->sortDesc()
            ->values()
            ->map(fn (string $ym) => [
                'value' => $ym,
                'label' => Carbon::createFromFormat('Y-m', $ym)->locale('id')->translatedFormat('F Y'),
            ])
            ->all();

        return Inertia::render('AuditChecklists/Index', [
            'checklists'       => $records->map(fn (AuditChecklist $c) => $this->serializeSummary($c))->values(),
            'summary'          => $summary,
            'filters'          => $filters,
            'templates'        => $templates,
            'stores'           => $stores,
            'businessEntities' => $businessEntities,
            'periodOptions'    => $periodOptions,
            'defaultPeriod'    => Carbon::now()->format('Y-m'),
            'canManageMasters' => (bool) $request->user()?->hasRole('admin'),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('AuditChecklists/Form', [
            'checklist'         => null,
            'initialTemplateId' => $request->filled('template_id') ? (int) $request->query('template_id') : null,
            ...$this->formOptions($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validateAndPrepare($request);
        $date = Carbon::parse($payload['check_date']);

        $checklist = AuditChecklist::create([
            ...$payload,
            'checklist_number' => AuditChecklist::nextNumberForDate($date),
            'created_by'       => $request->user()?->id,
        ]);

        $msg = $checklist->status === AuditChecklist::STATUS_DRAFT
            ? "Draft Form Ceklis ({$checklist->checklist_number}) berhasil disimpan."
            : "Form Ceklis Audit ({$checklist->checklist_number}) berhasil disimpan.";

        return redirect()
            ->route('audit-checklists.show', $checklist->id)
            ->with('success', $msg);
    }

    public function show(AuditChecklist $auditChecklist): Response
    {
        $auditChecklist->load(['audit:id,audit_number', 'creator:id,name']);

        $sections = is_array($auditChecklist->responses) ? $auditChecklist->responses : [];
        $failedItems = [];
        $itemNo = 1;

        foreach ($sections as $sIdx => $sec) {
            $letter = chr(65 + ($sIdx % 26));
            foreach (($sec['items'] ?? []) as $item) {
                if (($item['answer'] ?? null) === AuditChecklist::ANSWER_NOT_VERIFIED) {
                    $failedItems[] = [
                        'no'            => $itemNo,
                        'section_label' => "{$letter}. " . ($sec['title'] ?? ''),
                        'label'         => $item['label'] ?? '-',
                        'note'          => $item['note'] ?? '',
                    ];
                }
                $itemNo++;
            }
        }

        return Inertia::render('AuditChecklists/Show', [
            'checklist' => [
                ...$this->serializeSummary($auditChecklist),
                'general_notes' => $auditChecklist->general_notes,
                'responses'     => $sections,
                'failed_items'  => $failedItems,
            ],
        ]);
    }

    public function edit(Request $request, AuditChecklist $auditChecklist): Response
    {
        return Inertia::render('AuditChecklists/Form', [
            'checklist' => [
                'id'                    => $auditChecklist->id,
                'checklist_number'      => $auditChecklist->checklist_number,
                'checklist_template_id' => $auditChecklist->checklist_template_id,
                'template_name'         => $auditChecklist->template_name,
                'target_type'           => $auditChecklist->target_type ?: AuditChecklist::TARGET_STORE,
                'store_id'              => $auditChecklist->store_id,
                'store_name'            => $auditChecklist->store_name,
                'business_entity'       => $auditChecklist->business_entity ?? '',
                'business_entity_id'    => $auditChecklist->business_entity_id,
                'audit_id'              => $auditChecklist->audit_id,
                'check_date'            => $auditChecklist->check_date?->format('Y-m-d'),
                'audit_mode'            => $auditChecklist->audit_mode ?? '',
                'auditor_name'          => $auditChecklist->auditor_name,
                'auditee_pic'           => $auditChecklist->auditee_pic ?? '',
                'general_notes'         => $auditChecklist->general_notes ?? '',
                'status'                => $auditChecklist->status,
                'responses'             => is_array($auditChecklist->responses) ? $auditChecklist->responses : [],
            ],
            'initialTemplateId' => $auditChecklist->checklist_template_id,
            ...$this->formOptions($request),
        ]);
    }

    public function update(Request $request, AuditChecklist $auditChecklist): RedirectResponse
    {
        $payload = $this->validateAndPrepare($request, $auditChecklist);
        $auditChecklist->update($payload);

        $msg = $auditChecklist->status === AuditChecklist::STATUS_DRAFT
            ? "Draft Form Ceklis ({$auditChecklist->checklist_number}) berhasil diperbarui."
            : "Form Ceklis Audit ({$auditChecklist->checklist_number}) berhasil diperbarui.";

        return redirect()
            ->route('audit-checklists.show', $auditChecklist->id)
            ->with('success', $msg);
    }

    public function destroy(AuditChecklist $auditChecklist): RedirectResponse
    {
        $number = $auditChecklist->checklist_number;
        $auditChecklist->delete();

        return redirect()
            ->route('audit-checklists.index')
            ->with('success', "Form Ceklis Audit ({$number}) berhasil dihapus.");
    }

    public function exportExcel(
        AuditChecklist $auditChecklist,
        AuditChecklistExcelExportService $exporter
    ): BinaryFileResponse {
        $auditChecklist->load('audit:id,audit_number');

        return $exporter->export($auditChecklist);
    }

    public function exportPdf(
        AuditChecklist $auditChecklist,
        AuditChecklistPdfExportService $exporter
    ): HttpResponse {
        $auditChecklist->load('audit:id,audit_number');

        return $exporter->export($auditChecklist);
    }

    public function exportMatrixExcel(
        Request $request,
        AuditChecklistExcelExportService $exporter
    ): BinaryFileResponse|RedirectResponse {
        $rawTemplateId = trim((string) $request->input('template_id', 'all'));
        $period = trim((string) $request->input('period', ''));
        $businessEntity = trim((string) $request->input('business_entity', ''));

        if ($rawTemplateId === '' || $rawTemplateId === 'all') {
            return $exporter->exportFullWorkbook(
                $period !== '' ? $period : null,
                $businessEntity !== '' ? $businessEntity : null
            );
        }

        $templateId = (int) $rawTemplateId;
        $template = ChecklistTemplate::with(['sections.items'])->find($templateId);
        if (!$template) {
            return redirect()
                ->route('audit-checklists.index')
                ->with('error', 'Pilih Template Ceklis terlebih dahulu untuk mengunduh rekap Excel.');
        }

        $query = AuditChecklist::query()
            ->where('checklist_template_id', $template->id)
            ->orderBy('check_date')
            ->orderBy('store_name');

        if (preg_match('/^\d{4}-\d{2}$/', $period)) {
            [$year, $month] = explode('-', $period);
            $query->whereYear('check_date', (int) $year)
                ->whereMonth('check_date', (int) $month);
        }

        if ($businessEntity !== '') {
            $matchedEntity = BusinessEntity::resolveForStore($businessEntity)->first();
            $query->where(function ($q) use ($businessEntity, $matchedEntity) {
                $q->where('business_entity', 'like', '%' . $businessEntity . '%');
                if ($matchedEntity) {
                    $q->orWhere('business_entity_id', $matchedEntity->id)
                        ->orWhere('business_entity', 'like', '%' . $matchedEntity->name . '%')
                        ->orWhere('business_entity', 'like', '%' . $matchedEntity->letterheadName() . '%');
                }
            });
        }

        $checklists = $query->get();
        if ($checklists->isEmpty()) {
            return redirect()
                ->route('audit-checklists.index', array_filter([
                    'template_id'     => $template->id,
                    'period'          => $period ?: null,
                    'business_entity' => $businessEntity ?: null,
                ]))
                ->with('error', "Belum ada hasil Form Ceklis untuk template \"{$template->name}\" pada filter yang dipilih.");
        }

        return $exporter->exportMatrix($template, $checklists, $period ?: null);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Request $request): array
    {
        $templates = ChecklistTemplate::active()
            ->with(['activeSections.activeItems'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ChecklistTemplate $tpl) => [
                'id'              => $tpl->id,
                'name'            => $tpl->name,
                'description'     => $tpl->description,
                'store_type_code' => $tpl->store_type_code,
                'sections'        => $tpl->activeSections->values()->map(fn ($sec) => [
                    'id'    => $sec->id,
                    'title' => $sec->title,
                    'items' => $sec->activeItems->values()->map(fn ($item) => [
                        'id'     => $item->id,
                        'label'  => $item->label,
                        'answer' => null,
                        'note'   => '',
                    ])->all(),
                ])->all(),
            ])
            ->values();

        $stores = Store::active()
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'type', 'business_entity'])
            ->map(fn (Store $s) => [
                'id'              => $s->id,
                'code'            => $s->code,
                'name'            => $s->name,
                'type'            => $s->type,
                'business_entity' => $s->business_entity,
            ])
            ->values();

        $audits = Audit::query()
            ->with('store:id,name,code')
            ->orderByDesc('audit_date')
            ->limit(150)
            ->get(['id', 'audit_number', 'store_id', 'audit_date'])
            ->map(fn (Audit $a) => [
                'id'           => $a->id,
                'audit_number' => $a->audit_number,
                'store_id'     => $a->store_id,
                'label'        => $a->audit_number . ($a->store ? " — {$a->store->name}" : ''),
            ])
            ->values();

        $auditorSuggestions = User::query()
            ->orderBy('name')
            ->pluck('name')
            ->filter()
            ->unique()
            ->values();

        $businessEntities = BusinessEntity::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (BusinessEntity $e) => [
                'id'          => $e->id,
                'name'        => $e->name,
                'legal_name'  => $e->letterheadName(),
                'letter_code' => $e->letterCode(),
            ])
            ->values();

        return [
            'templates'          => $templates,
            'stores'             => $stores,
            'businessEntities'   => $businessEntities,
            'audits'             => $audits,
            'auditorSuggestions' => $auditorSuggestions,
            'defaultAuditor'     => $request->user()?->name ?? '',
            'today'              => Carbon::now()->format('Y-m-d'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAndPrepare(Request $request, ?AuditChecklist $existing = null): array
    {
        $validated = $request->validate([
            'checklist_template_id'         => ['nullable', 'exists:checklist_templates,id'],
            'template_name'                 => ['nullable', 'string', 'max:150'],
            'target_type'                   => ['required', Rule::in([AuditChecklist::TARGET_STORE, AuditChecklist::TARGET_BUSINESS_ENTITY])],
            'store_id'                      => ['nullable', 'required_if:target_type,' . AuditChecklist::TARGET_STORE, 'exists:stores,id'],
            'business_entity_id'            => ['nullable', 'exists:business_entities,id'],
            'business_entity'               => ['nullable', 'required_if:target_type,' . AuditChecklist::TARGET_BUSINESS_ENTITY, 'string', 'max:200'],
            'audit_id'                      => ['nullable', 'exists:audits,id'],
            'check_date'                    => ['required', 'date'],
            'audit_mode'                    => ['nullable', 'string', 'max:50'],
            'auditor_name'                  => ['required', 'string', 'max:150'],
            'auditee_pic'                   => ['nullable', 'string', 'max:150'],
            'general_notes'                 => ['nullable', 'string', 'max:3000'],
            'status'                        => ['required', 'in:DRAFT,COMPLETED'],
            'responses'                     => ['required', 'array', 'min:1'],
            'responses.*.title'             => ['required', 'string', 'max:200'],
            'responses.*.items'             => ['required', 'array', 'min:1'],
            'responses.*.items.*.label'     => ['required', 'string', 'max:500'],
            'responses.*.items.*.answer'    => ['nullable', 'in:VERIFIED,NOT_VERIFIED,NA'],
            'responses.*.items.*.note'      => ['nullable', 'string', 'max:500'],
        ], [
            'store_id.required_if'        => 'Pilih Unit / Toko / Gudang / Cabang terlebih dahulu.',
            'business_entity.required_if' => 'Pilih atau ketik nama Badan Usaha terlebih dahulu.',
            'responses.required'          => 'Daftar item ceklis tidak boleh kosong.',
        ]);

        $targetType = $validated['target_type'];
        $store = !empty($validated['store_id'])
            ? Store::withTrashed()->findOrFail($validated['store_id'])
            : null;
        $template = !empty($validated['checklist_template_id'])
            ? ChecklistTemplate::find($validated['checklist_template_id'])
            : null;

        $templateName = $template?->name
            ?? (filled($validated['template_name'] ?? null) ? trim((string) $validated['template_name']) : null)
            ?? $existing?->template_name
            ?? 'Form Ceklis Audit';

        $rawEntityInput = trim((string) ($validated['business_entity'] ?? ''));
        $entityModel = !empty($validated['business_entity_id'])
            ? BusinessEntity::find($validated['business_entity_id'])
            : null;

        if (!$entityModel && $rawEntityInput !== '') {
            $entityModel = BusinessEntity::resolveForStore($rawEntityInput)->first();
        }

        if ($targetType === AuditChecklist::TARGET_BUSINESS_ENTITY) {
            $resolvedEntityName = $entityModel
                ? $entityModel->letterheadName()
                : $rawEntityInput;
            $storeId = null;
            $storeName = $resolvedEntityName;
            $storeCode = $entityModel?->letterCode();
            $businessEntityName = $resolvedEntityName;
            $businessEntityId = $entityModel?->id;
        } else {
            $resolvedEntityText = $rawEntityInput !== ''
                ? $rawEntityInput
                : (string) ($store?->business_entity ?? '');
            if (!$entityModel && $resolvedEntityText !== '') {
                $entityModel = BusinessEntity::resolveForStore($resolvedEntityText)->first();
            }
            $storeId = $store?->id;
            $storeName = $store?->name ?? '-';
            $storeCode = $store?->code;
            $businessEntityName = $resolvedEntityText !== '' ? $resolvedEntityText : null;
            $businessEntityId = $entityModel?->id;
        }

        $cleanSections = [];
        foreach ($validated['responses'] as $sec) {
            $cleanItems = [];
            foreach (($sec['items'] ?? []) as $item) {
                $ans = $item['answer'] ?? null;
                if (!in_array($ans, [AuditChecklist::ANSWER_VERIFIED, AuditChecklist::ANSWER_NOT_VERIFIED, AuditChecklist::ANSWER_NA], true)) {
                    $ans = null;
                }
                $cleanItems[] = [
                    'id'     => isset($item['id']) ? (int) $item['id'] : null,
                    'label'  => trim((string) $item['label']),
                    'answer' => $ans,
                    'note'   => trim((string) ($item['note'] ?? '')),
                ];
            }
            $cleanSections[] = [
                'id'    => isset($sec['id']) ? (int) $sec['id'] : null,
                'title' => trim((string) $sec['title']),
                'items' => $cleanItems,
            ];
        }

        $summary = AuditChecklist::summarizeResponses($cleanSections);

        return [
            'checklist_template_id' => $template?->id ?? $existing?->checklist_template_id,
            'template_name'         => $templateName,
            'target_type'           => $targetType,
            'store_id'              => $storeId,
            'store_name'            => $storeName,
            'store_code'            => $storeCode,
            'business_entity'       => $businessEntityName,
            'business_entity_id'    => $businessEntityId,
            'audit_id'              => !empty($validated['audit_id']) ? (int) $validated['audit_id'] : null,
            'check_date'            => Carbon::parse($validated['check_date'])->format('Y-m-d'),
            'audit_mode'            => filled($validated['audit_mode'] ?? null) ? trim((string) $validated['audit_mode']) : null,
            'auditor_name'          => trim((string) $validated['auditor_name']),
            'auditee_pic'           => filled($validated['auditee_pic'] ?? null) ? trim((string) $validated['auditee_pic']) : null,
            'general_notes'         => filled($validated['general_notes'] ?? null) ? trim((string) $validated['general_notes']) : null,
            'status'                => $validated['status'],
            'responses'             => $cleanSections,
            ...$summary,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSummary(AuditChecklist $c): array
    {
        return [
            'id'                 => $c->id,
            'checklist_number'   => $c->checklist_number,
            'template_id'        => $c->checklist_template_id,
            'template_name'      => $c->template_name,
            'target_type'        => $c->target_type ?: AuditChecklist::TARGET_STORE,
            'store_id'           => $c->store_id,
            'store_name'         => $c->store_name,
            'store_code'         => $c->store_code,
            'business_entity'    => $c->business_entity,
            'business_entity_id' => $c->business_entity_id,
            'audit_id'           => $c->audit_id,
            'audit_number'       => $c->audit?->audit_number,
            'check_date'         => $c->check_date?->format('Y-m-d'),
            'check_date_display' => $c->check_date?->format('d/m/Y'),
            'audit_mode'         => $c->audit_mode,
            'auditor_name'       => $c->auditor_name,
            'auditee_pic'        => $c->auditee_pic,
            'status'             => $c->status,
            'status_label'       => $c->statusLabel(),
            'total_items'        => (int) $c->total_items,
            'answered_items'     => (int) $c->answered_items,
            'verified_count'     => (int) $c->verified_count,
            'not_verified_count' => (int) $c->not_verified_count,
            'na_count'           => (int) $c->na_count,
            'compliance_score'   => (float) $c->compliance_score,
            'creator_name'       => $c->creator?->name,
        ];
    }
}
