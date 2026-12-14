<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\AuditChecklist;
use App\Models\AuditChecklistHistory;
use App\Models\BusinessEntity;
use App\Models\ChecklistTemplate;
use App\Models\Store;
use App\Models\User;
use App\Services\AuditChecklistExcelExportService;
use App\Services\AuditChecklistPdfExportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

    public function dashboard(Request $request): Response
    {
        $dbPeriods = AuditChecklist::query()
            ->whereNotNull('check_date')
            ->distinct()
            ->pluck('check_date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m'))
            ->filter();

        $recentPeriods = collect(range(0, 5))
            ->map(fn (int $i) => Carbon::now()->startOfMonth()->subMonths($i)->format('Y-m'));

        $allPeriods = $dbPeriods->merge($recentPeriods)->unique()->sortDesc()->values();
        $defaultPeriod = $dbPeriods->sortDesc()->first() ?: Carbon::now()->format('Y-m');

        $mode = in_array($request->input('mode'), ['monthly', 'weekly'], true)
            ? (string) $request->input('mode')
            : 'monthly';

        $period = trim((string) $request->input('period', $defaultPeriod));
        if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
            $period = $defaultPeriod;
        }

        $week = trim((string) $request->input('week', ''));
        if (!in_array($week, ['', '1', '2', '3', '4', '5'], true)) {
            $week = '';
        }

        $division = trim((string) $request->input('division', 'all'));
        if (!in_array($division, ['all', 'finance', 'retail_hp', 'retail_ev', 'distribusi'], true)) {
            $division = 'all';
        }

        $statusFilter = trim((string) $request->input('status', 'all'));
        if (!in_array($statusFilter, ['all', 'pending', 'completed', 'draft'], true)) {
            $statusFilter = 'all';
        }

        $search = trim((string) $request->input('search', ''));

        [$year, $month] = array_map('intval', explode('-', $period));
        $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $templatesBySlug = ChecklistTemplate::active()
            ->whereIn('slug', ['audit-finance', 'audit-retail-toko-hp', 'audit-retail-auto-ev', 'audit-distribusi-gudang'])
            ->get()
            ->keyBy('slug');

        // Load all checklists within the selected month for weekly breakdown + filtering
        $monthChecklists = AuditChecklist::with('template:id,slug,name')
            ->whereBetween('check_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->orderByDesc('check_date')
            ->orderByDesc('id')
            ->get();

        // Filter checklists by week if weekly mode + specific week chosen
        $weekRanges = $this->monthWeekRanges($monthStart);
        $activeChecklists = $monthChecklists;
        if ($mode === 'weekly' && $week !== '' && isset($weekRanges[(int) $week])) {
            $wr = $weekRanges[(int) $week];
            $activeChecklists = $monthChecklists->filter(function (AuditChecklist $c) use ($wr) {
                $day = (int) $c->check_date->day;
                return $day >= $wr['start_day'] && $day <= $wr['end_day'];
            })->values();
        }

        // Build target units per division
        $entities = BusinessEntity::active()
            ->whereNotIn('letter_code', ['AEV', 'ONL', 'LN', 'AF'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->filter(fn (BusinessEntity $e) => !in_array(strtoupper(trim($e->name)), ['AUTOEV', 'ONLINE', 'LAINNYA', 'AUDIT FINANCE'], true))
            ->values();

        $allActiveStores = Store::active()
            ->where('code', 'not like', 'EX-%')
            ->orderBy('name')
            ->get();

        $isAutoEvStore = function (Store $s): bool {
            $code = strtoupper(trim((string) $s->code));
            $name = strtoupper(trim((string) $s->name));
            $be = strtoupper(trim((string) $s->business_entity));
            return str_starts_with($code, 'TM') && $code !== 'TMEGU'
                || str_contains($name, 'AUTO EV')
                || str_contains($be, 'AUTOEV')
                || str_contains($be, 'AUTO EV')
                || str_contains($be, 'KENDARAAN LISTRIK');
        };

        $retailEvStores = $allActiveStores
            ->filter(fn (Store $s) => $s->type === 'toko' && $isAutoEvStore($s))
            ->values();

        $retailHpStores = $allActiveStores
            ->filter(function (Store $s) use ($isAutoEvStore) {
                $code = strtoupper(trim((string) $s->code));
                return $s->type === 'toko'
                    && !$isAutoEvStore($s)
                    && !str_starts_with($code, 'KSP')
                    && !str_starts_with($code, 'LS-');
            })
            ->values();

        $distribusiStores = $allActiveStores
            ->filter(fn (Store $s) => $s->type === 'gudang')
            ->values();

        $divisionMeta = [
            'finance' => [
                'key'         => 'finance',
                'label'       => 'Audit Finance',
                'short'       => 'Finance',
                'slug'        => 'audit-finance',
                'template_id' => $templatesBySlug->get('audit-finance')?->id,
                'target_type' => AuditChecklist::TARGET_BUSINESS_ENTITY,
            ],
            'retail_hp' => [
                'key'         => 'retail_hp',
                'label'       => 'Retail — Toko HP',
                'short'       => 'Retail HP',
                'slug'        => 'audit-retail-toko-hp',
                'template_id' => $templatesBySlug->get('audit-retail-toko-hp')?->id,
                'target_type' => AuditChecklist::TARGET_STORE,
            ],
            'retail_ev' => [
                'key'         => 'retail_ev',
                'label'       => 'Retail — Auto EV',
                'short'       => 'Auto EV',
                'slug'        => 'audit-retail-auto-ev',
                'template_id' => $templatesBySlug->get('audit-retail-auto-ev')?->id,
                'target_type' => AuditChecklist::TARGET_STORE,
            ],
            'distribusi' => [
                'key'         => 'distribusi',
                'label'       => 'Audit Distribusi',
                'short'       => 'Distribusi',
                'slug'        => 'audit-distribusi-gudang',
                'template_id' => $templatesBySlug->get('audit-distribusi-gudang')?->id,
                'target_type' => AuditChecklist::TARGET_STORE,
            ],
        ];

        $matchFinance = function (BusinessEntity $be, AuditChecklist $chk): bool {
            if ($chk->business_entity_id && (int) $chk->business_entity_id === (int) $be->id) {
                return true;
            }
            $code = strtoupper(trim((string) $be->letterCode()));
            if ($code !== '' && strtoupper(trim((string) $chk->store_code)) === $code) {
                return true;
            }
            $legal = mb_strtolower(trim((string) $be->letterheadName()));
            $chkBe = mb_strtolower(trim((string) $chk->business_entity));
            return $legal !== '' && ($chkBe === $legal || mb_strtolower(trim((string) $chk->store_name)) === $legal);
        };

        $matchStore = function (Store $st, AuditChecklist $chk): bool {
            if ($chk->store_id && (int) $chk->store_id === (int) $st->id) {
                return true;
            }
            $code = strtoupper(trim((string) $st->code));
            return $code !== '' && strtoupper(trim((string) $chk->store_code)) === $code;
        };

        $units = collect();

        foreach ($divisionMeta as $divKey => $meta) {
            $divChecklists = $activeChecklists->filter(fn (AuditChecklist $c) => $c->template?->slug === $meta['slug']);

            if ($divKey === 'finance') {
                foreach ($entities as $be) {
                    $matched = $divChecklists->filter(fn (AuditChecklist $c) => $matchFinance($be, $c))->values();
                    $units->push($this->buildMonitorUnitRow(
                        $meta,
                        'be-' . $be->id,
                        $be->letterCode(),
                        $be->letterheadName(),
                        'Badan Usaha',
                        null,
                        $be->id,
                        $matched
                    ));
                }
            } else {
                $targetStores = match ($divKey) {
                    'retail_hp'  => $retailHpStores,
                    'retail_ev'  => $retailEvStores,
                    'distribusi' => $distribusiStores,
                };
                foreach ($targetStores as $st) {
                    $matched = $divChecklists->filter(fn (AuditChecklist $c) => $matchStore($st, $c))->values();
                    $units->push($this->buildMonitorUnitRow(
                        $meta,
                        'st-' . $st->id,
                        $st->code,
                        $st->name,
                        $st->business_entity ?: '-',
                        $st->id,
                        null,
                        $matched
                    ));
                }
            }
        }

        // Division Cards Summary (unaffected by division pill so all 4 cards remain clickable!)
        $divisionCards = collect($divisionMeta)->map(function (array $meta) use ($units) {
            $divUnits = $units->where('division', $meta['key']);
            $target = $divUnits->count();
            $completedUnits = $divUnits->where('status', 'COMPLETED');
            $draftUnits = $divUnits->where('status', 'DRAFT');
            $pendingUnits = $divUnits->where('status', 'PENDING');
            $avgComp = $completedUnits->count() > 0
                ? round((float) $completedUnits->avg('compliance_score'), 1)
                : 0.0;

            return [
                'key'             => $meta['key'],
                'label'           => $meta['label'],
                'short'           => $meta['short'],
                'template_id'     => $meta['template_id'],
                'target_count'    => $target,
                'completed_count' => $completedUnits->count(),
                'draft_count'     => $draftUnits->count(),
                'pending_count'   => $pendingUnits->count(),
                'coverage_pct'    => $target > 0 ? round(($completedUnits->count() / $target) * 100, 1) : 0.0,
                'avg_compliance'  => $avgComp,
            ];
        })->values();

        // Filter units by division
        $divisionUnits = $division === 'all'
            ? $units
            : $units->where('division', $division)->values();

        // KPI Summary for active division
        $completedDiv = $divisionUnits->where('status', 'COMPLETED');
        $draftDiv = $divisionUnits->where('status', 'DRAFT');
        $pendingDiv = $divisionUnits->where('status', 'PENDING');
        $targetTotal = $divisionUnits->count();
        $kpi = [
            'target_units'    => $targetTotal,
            'completed_units' => $completedDiv->count(),
            'pending_units'   => $pendingDiv->count(),
            'draft_units'     => $draftDiv->count(),
            'coverage_pct'    => $targetTotal > 0 ? round(($completedDiv->count() / $targetTotal) * 100, 1) : 0.0,
            'avg_compliance'  => $completedDiv->count() > 0 ? round((float) $completedDiv->avg('compliance_score'), 1) : 0.0,
            'total_failed'    => (int) $divisionUnits->sum('not_verified_count'),
        ];

        // Status & Search filter for unit list
        $filteredUnits = $divisionUnits;
        if ($statusFilter !== 'all') {
            $targetStatus = match ($statusFilter) {
                'pending'   => 'PENDING',
                'completed' => 'COMPLETED',
                'draft'     => 'DRAFT',
            };
            $filteredUnits = $filteredUnits->where('status', $targetStatus)->values();
        }
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $filteredUnits = $filteredUnits->filter(function (array $u) use ($needle) {
                return str_contains(mb_strtolower($u['code']), $needle)
                    || str_contains(mb_strtolower($u['name']), $needle)
                    || str_contains(mb_strtolower($u['sublabel']), $needle)
                    || str_contains(mb_strtolower($u['auditor_name'] ?? ''), $needle);
            })->values();
        }

        // Sort: Belum Diceklis first, then Draft, then Sudah Diceklis
        $statusOrder = ['PENDING' => 0, 'DRAFT' => 1, 'COMPLETED' => 2];
        $sortedUnits = $filteredUnits->sortBy([
            fn ($a, $b) => ($statusOrder[$a['status']] ?? 9) <=> ($statusOrder[$b['status']] ?? 9),
            fn ($a, $b) => strcmp($a['division'], $b['division']),
            fn ($a, $b) => strcmp($a['name'], $b['name']),
        ])->values();

        // Weekly Series inside the selected month (filtered by division if selected)
        $targetSlugForDiv = $division === 'all' ? null : ($divisionMeta[$division]['slug'] ?? null);
        $weeklyChecklists = $targetSlugForDiv
            ? $monthChecklists->filter(fn (AuditChecklist $c) => $c->template?->slug === $targetSlugForDiv)
            : $monthChecklists;

        $weeklySeries = collect($weekRanges)->map(function (array $wr, int $wNum) use ($weeklyChecklists) {
            $wItems = $weeklyChecklists->filter(function (AuditChecklist $c) use ($wr) {
                $d = (int) $c->check_date->day;
                return $d >= $wr['start_day'] && $d <= $wr['end_day'];
            });
            $completed = $wItems->where('status', AuditChecklist::STATUS_COMPLETED);
            return [
                'week'           => (string) $wNum,
                'label'          => "M{$wNum}",
                'range_label'    => $wr['label'],
                'completed'      => $completed->count(),
                'draft'          => $wItems->where('status', AuditChecklist::STATUS_DRAFT)->count(),
                'total'          => $wItems->count(),
                'avg_compliance' => $completed->count() > 0 ? round((float) $completed->avg('compliance_score'), 1) : 0.0,
                'failed_items'   => (int) $completed->sum('not_verified_count'),
            ];
        })->values();

        // Monthly Trend (last 6 periods)
        $monthlySeries = $allPeriods->take(6)->reverse()->values()->map(function (string $ym) use ($targetSlugForDiv) {
            [$y, $m] = array_map('intval', explode('-', $ym));
            $q = AuditChecklist::query()
                ->whereYear('check_date', $y)
                ->whereMonth('check_date', $m)
                ->where('status', AuditChecklist::STATUS_COMPLETED);
            if ($targetSlugForDiv) {
                $q->whereHas('template', fn ($t) => $t->where('slug', $targetSlugForDiv));
            }
            $rows = $q->get(['compliance_score', 'not_verified_count']);
            return [
                'period'         => $ym,
                'label'          => Carbon::createFromFormat('Y-m', $ym)->locale('id')->translatedFormat('M Y'),
                'completed'      => $rows->count(),
                'avg_compliance' => $rows->count() > 0 ? round((float) $rows->avg('compliance_score'), 1) : 0.0,
                'failed_items'   => (int) $rows->sum('not_verified_count'),
            ];
        })->values();

        $periodOptions = $allPeriods->map(fn (string $ym) => [
            'value' => $ym,
            'label' => Carbon::createFromFormat('Y-m', $ym)->locale('id')->translatedFormat('F Y'),
        ])->all();

        $weekOptions = collect($weekRanges)->map(fn (array $wr, int $wNum) => [
            'value' => (string) $wNum,
            'label' => "Minggu {$wNum} ({$wr['label']})",
        ])->values()->all();

        return Inertia::render('AuditChecklists/Dashboard', [
            'filters' => [
                'mode'     => $mode,
                'period'   => $period,
                'week'     => $week,
                'division' => $division,
                'status'   => $statusFilter,
                'search'   => $search,
            ],
            'periodLabel'   => $monthStart->copy()->locale('id')->translatedFormat('F Y'),
            'periodOptions' => $periodOptions,
            'weekOptions'   => $weekOptions,
            'kpi'           => $kpi,
            'divisionCards' => $divisionCards,
            'weeklySeries'  => $weeklySeries,
            'monthlySeries' => $monthlySeries,
            'units'         => $sortedUnits,
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('AuditChecklists/Form', [
            'checklist'               => null,
            'initialTemplateId'       => $request->filled('template_id') ? (int) $request->query('template_id') : null,
            'initialStoreId'          => $request->filled('store_id') ? (string) $request->query('store_id') : '',
            'initialBusinessEntityId' => $request->filled('business_entity_id') ? (int) $request->query('business_entity_id') : null,
            ...$this->formOptions($request),
        ]);
    }

    public function checkDuplicate(Request $request): JsonResponse
    {
        $templateId = (int) $request->query('template_id', 0);
        $targetType = trim((string) $request->query('target_type', AuditChecklist::TARGET_STORE));
        $storeId = $request->filled('store_id') ? (int) $request->query('store_id') : null;
        $entityId = $request->filled('business_entity_id') ? (int) $request->query('business_entity_id') : null;
        $entityName = trim((string) $request->query('business_entity', ''));
        $checkDate = trim((string) $request->query('check_date', ''));
        $ignoreId = $request->filled('ignore_id') ? (int) $request->query('ignore_id') : null;

        if (!$templateId || $checkDate === '' || !in_array($targetType, [AuditChecklist::TARGET_STORE, AuditChecklist::TARGET_BUSINESS_ENTITY], true)) {
            return response()->json(['duplicate' => null]);
        }

        if ($targetType === AuditChecklist::TARGET_BUSINESS_ENTITY && !$entityId && $entityName !== '') {
            $resolved = BusinessEntity::resolveForStore($entityName)->first();
            if ($resolved) {
                $entityId = $resolved->id;
                $entityName = $resolved->letterheadName();
            }
        }

        $dup = AuditChecklist::findExistingForPeriod(
            $templateId,
            $targetType,
            $storeId,
            $entityId,
            $entityName,
            Carbon::parse($checkDate),
            $ignoreId
        );

        if (!$dup) {
            return response()->json(['duplicate' => null]);
        }

        return response()->json([
            'duplicate' => [
                'id'                 => $dup->id,
                'checklist_number'   => $dup->checklist_number,
                'status_label'       => $dup->statusLabel(),
                'auditor_name'       => $dup->auditor_name,
                'check_date_display' => $dup->check_date?->format('d/m/Y'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validateAndPrepare($request);
        $date = Carbon::parse($payload['check_date']);

        $existing = AuditChecklist::findExistingForPeriod(
            $payload['checklist_template_id'],
            $payload['target_type'],
            $payload['store_id'],
            $payload['business_entity_id'],
            $payload['business_entity'],
            $date
        );

        if ($existing) {
            throw ValidationException::withMessages([
                'duplicate' => "Ceklis untuk unit/badan usaha dan periode ini sudah ada ({$existing->checklist_number} — {$existing->auditor_name}, {$existing->check_date?->format('d/m/Y')}). Buka & Edit data tersebut agar tidak double.",
            ]);
        }

        $checklist = AuditChecklist::create([
            ...$payload,
            'checklist_number' => AuditChecklist::nextNumberForDate($date),
            'created_by'       => $request->user()?->id,
        ]);

        $manualCount = $this->countManualItems($payload['responses']);
        $manualNote = $manualCount > 0 ? ", +{$manualCount} item manual" : '';

        AuditChecklistHistory::create([
            'audit_checklist_id' => $checklist->id,
            'user_id'            => $request->user()?->id,
            'user_name'          => $request->user()?->name ?? $checklist->auditor_name,
            'action'             => AuditChecklistHistory::ACTION_CREATED,
            'summary'            => "Membuat ceklis ({$checklist->statusLabel()}, {$checklist->answered_items}/{$checklist->total_items} terisi{$manualNote})",
            'changes'            => null,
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
        $auditChecklist->load(['audit:id,audit_number', 'creator:id,name', 'histories']);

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
                'histories'     => $auditChecklist->histories->map(fn (AuditChecklistHistory $h) => [
                    'id'         => $h->id,
                    'user_name'  => $h->user_name,
                    'action'     => $h->action,
                    'summary'    => $h->summary,
                    'changes'    => is_array($h->changes) ? $h->changes : [],
                    'created_at' => $h->created_at?->format('d/m/Y H:i'),
                ])->values(),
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
        $before = [
            'status'        => $auditChecklist->status,
            'check_date'    => $auditChecklist->check_date?->format('Y-m-d'),
            'auditor_name'  => $auditChecklist->auditor_name,
            'auditee_pic'   => $auditChecklist->auditee_pic,
            'audit_mode'    => $auditChecklist->audit_mode,
            'general_notes' => $auditChecklist->general_notes,
            'responses'     => is_array($auditChecklist->responses) ? $auditChecklist->responses : [],
        ];

        $payload = $this->validateAndPrepare($request, $auditChecklist);
        $auditChecklist->update($payload);

        $diff = $this->computeChecklistDiffs($before, $payload);
        if ($diff['changes'] !== []) {
            AuditChecklistHistory::create([
                'audit_checklist_id' => $auditChecklist->id,
                'user_id'            => $request->user()?->id,
                'user_name'          => $request->user()?->name ?? $auditChecklist->auditor_name,
                'action'             => AuditChecklistHistory::ACTION_UPDATED,
                'summary'            => $diff['summary'],
                'changes'            => array_slice($diff['changes'], 0, 50),
            ]);
        }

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
     * Split a calendar month into up to 5 clean weekly date buckets (1-7, 8-14, 15-21, 22-28, 29-end).
     *
     * @return array<int, array{start_day: int, end_day: int, label: string}>
     */
    private function monthWeekRanges(Carbon $monthStart): array
    {
        $daysInMonth = $monthStart->daysInMonth;
        $shortMonth = $monthStart->copy()->locale('id')->translatedFormat('M');
        $buckets = [
            1 => [1, min(7, $daysInMonth)],
            2 => [8, min(14, $daysInMonth)],
            3 => [15, min(21, $daysInMonth)],
            4 => [22, min(28, $daysInMonth)],
        ];
        if ($daysInMonth > 28) {
            $buckets[5] = [29, $daysInMonth];
        }

        $out = [];
        foreach ($buckets as $num => [$s, $e]) {
            $out[$num] = [
                'start_day' => $s,
                'end_day'   => $e,
                'label'     => "{$s}–{$e} {$shortMonth}",
            ];
        }

        return $out;
    }

    /**
     * Build one clean unit row for the Monitoring Dashboard (Pending vs Draft vs Completed).
     *
     * @param  array<string, mixed>  $meta
     * @param  \Illuminate\Support\Collection<int, AuditChecklist>  $matched
     * @return array<string, mixed>
     */
    private function buildMonitorUnitRow(
        array $meta,
        string $uid,
        string $code,
        string $name,
        string $sublabel,
        ?int $storeId,
        ?int $businessEntityId,
        \Illuminate\Support\Collection $matched
    ): array {
        $completed = $matched->firstWhere('status', AuditChecklist::STATUS_COMPLETED);
        $draft = $matched->firstWhere('status', AuditChecklist::STATUS_DRAFT);
        $latest = $completed ?? $draft;

        $status = $completed
            ? 'COMPLETED'
            : ($draft ? 'DRAFT' : 'PENDING');

        return [
            'uid'                => $uid,
            'division'           => $meta['key'],
            'division_label'     => $meta['short'],
            'template_id'        => $meta['template_id'],
            'target_type'        => $meta['target_type'],
            'store_id'           => $storeId,
            'business_entity_id' => $businessEntityId,
            'code'               => $code,
            'name'               => $name,
            'sublabel'           => $sublabel,
            'status'             => $status,
            'checks_count'       => $matched->count(),
            'checklist_id'       => $latest?->id,
            'checklist_number'   => $latest?->checklist_number,
            'check_date_display' => $latest?->check_date?->format('d/m/Y'),
            'auditor_name'       => $latest?->auditor_name,
            'audit_mode'         => $latest?->audit_mode,
            'compliance_score'   => $latest ? (float) $latest->compliance_score : null,
            'not_verified_count' => $latest ? (int) $latest->not_verified_count : 0,
            'verified_count'     => $latest ? (int) $latest->verified_count : 0,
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
            'business_entity'               => ['nullable', 'required_if:target_type,' . AuditChecklist::TARGET_BUSINESS_ENTITY, 'string', 'max:1000'],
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
            'responses.*.items.*.is_manual' => ['nullable', 'boolean'],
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
            $storeCode = filled($store?->code) ? mb_substr(trim((string) $store->code), 0, 255) : null;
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
                    'id'        => isset($item['id']) ? (int) $item['id'] : null,
                    'label'     => trim((string) $item['label']),
                    'answer'    => $ans,
                    'note'      => trim((string) ($item['note'] ?? '')),
                    'is_manual' => !empty($item['is_manual']),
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

    /**
     * @param  array<int, array<string, mixed>>  $sections
     */
    private function countManualItems(array $sections): int
    {
        $count = 0;
        foreach ($sections as $sec) {
            foreach (($sec['items'] ?? []) as $it) {
                if (!empty($it['is_manual'])) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Compute human-readable change summary & item-level diff between updates.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{summary: string, changes: array<int, array{label: string, from: string, to: string}>}
     */
    private function computeChecklistDiffs(array $before, array $after): array
    {
        $changes = [];
        $itemChangedCount = 0;
        $manualAddedCount = 0;

        if (($before['status'] ?? '') !== ($after['status'] ?? '')) {
            $changes[] = [
                'label' => 'Status Ceklis',
                'from'  => ($before['status'] ?? '') === AuditChecklist::STATUS_DRAFT ? 'Draft' : 'Selesai',
                'to'    => ($after['status'] ?? '') === AuditChecklist::STATUS_DRAFT ? 'Draft' : 'Selesai',
            ];
        }
        if (($before['check_date'] ?? '') !== ($after['check_date'] ?? '')) {
            $changes[] = [
                'label' => 'Tanggal Pemeriksaan',
                'from'  => (string) ($before['check_date'] ?? '-'),
                'to'    => (string) ($after['check_date'] ?? '-'),
            ];
        }
        if (trim((string) ($before['auditor_name'] ?? '')) !== trim((string) ($after['auditor_name'] ?? ''))) {
            $changes[] = [
                'label' => 'Auditor',
                'from'  => (string) ($before['auditor_name'] ?? '-'),
                'to'    => (string) ($after['auditor_name'] ?? '-'),
            ];
        }
        if (trim((string) ($before['general_notes'] ?? '')) !== trim((string) ($after['general_notes'] ?? ''))) {
            $changes[] = [
                'label' => 'Catatan Umum',
                'from'  => mb_substr(trim((string) ($before['general_notes'] ?? '')) ?: '-', 0, 80),
                'to'    => mb_substr(trim((string) ($after['general_notes'] ?? '')) ?: '-', 0, 80),
            ];
        }

        // Index old items by id or normalized section||label
        $oldById = [];
        $oldByKey = [];
        foreach (($before['responses'] ?? []) as $sec) {
            $secKey = mb_strtolower(trim((string) ($sec['title'] ?? '')));
            foreach (($sec['items'] ?? []) as $it) {
                if (!empty($it['id'])) {
                    $oldById[(int) $it['id']] = $it;
                }
                $key = $secKey . '||' . mb_strtolower(trim((string) ($it['label'] ?? '')));
                $oldByKey[$key] = $it;
            }
        }

        foreach (($after['responses'] ?? []) as $sec) {
            $secKey = mb_strtolower(trim((string) ($sec['title'] ?? '')));
            foreach (($sec['items'] ?? []) as $it) {
                $label = trim((string) ($it['label'] ?? ''));
                $key = $secKey . '||' . mb_strtolower($label);
                $prev = !empty($it['id']) && isset($oldById[(int) $it['id']])
                    ? $oldById[(int) $it['id']]
                    : ($oldByKey[$key] ?? null);

                if ($prev === null) {
                    $manualAddedCount++;
                    $changes[] = [
                        'label' => 'Item Manual Ditambah: ' . $label,
                        'from'  => '-',
                        'to'    => AuditChecklist::answerLabel($it['answer'] ?? null),
                    ];
                    continue;
                }

                $prevAns = $prev['answer'] ?? null;
                $newAns = $it['answer'] ?? null;
                $prevNote = trim((string) ($prev['note'] ?? ''));
                $newNote = trim((string) ($it['note'] ?? ''));

                if ($prevAns !== $newAns) {
                    $itemChangedCount++;
                    $changes[] = [
                        'label' => $label,
                        'from'  => AuditChecklist::answerLabel($prevAns),
                        'to'    => AuditChecklist::answerLabel($newAns),
                    ];
                } elseif ($prevNote !== $newNote) {
                    $itemChangedCount++;
                    $changes[] = [
                        'label' => 'Catatan: ' . $label,
                        'from'  => $prevNote !== '' ? $prevNote : '-',
                        'to'    => $newNote !== '' ? $newNote : '-',
                    ];
                }
            }
        }

        $parts = [];
        if ($itemChangedCount > 0) {
            $parts[] = "{$itemChangedCount} item diubah";
        }
        if ($manualAddedCount > 0) {
            $parts[] = "{$manualAddedCount} item manual ditambah";
        }
        if ($parts === [] && $changes !== []) {
            $parts[] = count($changes) . ' informasi diperbarui';
        }

        return [
            'summary' => $parts !== [] ? 'Memperbarui ceklis (' . implode(', ', $parts) . ')' : 'Memperbarui ceklis',
            'changes' => $changes,
        ];
    }
}
