<?php

namespace App\Http\Controllers\Auditor;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\Finding;
use App\Models\QualityFinding;
use App\Services\QualityFindingExcelExportService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QualityFindingController extends Controller
{
    private function getRoutePrefix(Request $request): string
    {
        $user = $request->user();
        if (!$user) return 'coordinator.';
        $isAuditorOnly = $user->isAuditor() && ! $user->isAdmin() && ! $user->isCoordinator() && ! $user->isChief() && ! $user->isAsmen();
        return $isAuditorOnly ? 'auditor.' : 'coordinator.';
    }

    /**
     * @return array{search: string, month: string, year: string, category: string}
     */
    private function extractFilters(Request $request): array
    {
        $rawMonth = trim((string) $request->query('month', ''));
        $month = ctype_digit($rawMonth) && (int) $rawMonth >= 1 && (int) $rawMonth <= 12
            ? (string) (int) $rawMonth
            : '';

        $rawYear = trim((string) $request->query('year', ''));
        $year = preg_match('/^\d{4}$/', $rawYear) ? $rawYear : '';

        $rawCategory = trim((string) $request->query('category', ''));
        $validCategories = array_keys(QualityFinding::categories());
        $category = in_array($rawCategory, $validCategories, true) ? $rawCategory : '';

        return [
            'search'   => trim((string) $request->query('search', '')),
            'month'    => $month,
            'year'     => $year,
            'category' => $category,
        ];
    }

    /**
     * @param  array{search: string, month: string, year: string, category: string}  $filters
     */
    private function buildFilteredQuery(Request $request, array $filters, bool $includeCategory = true): Builder
    {
        $user = $request->user();
        $isAuditorOnly = $user && $user->isAuditor()
            && ! $user->isAdmin()
            && ! $user->isCoordinator()
            && ! $user->isChief()
            && ! $user->isAsmen();

        $query = QualityFinding::with(['finding.category', 'finding.sop', 'audit.store', 'reporter'])
            ->orderBy('created_at', 'desc');

        if ($isAuditorOnly) {
            $query->whereHas('audit', function (Builder $q) use ($user) {
                $q->forAuditor($user->id);
            });
        }

        if ($filters['year'] !== '') {
            $query->whereYear('created_at', (int) $filters['year']);
        }

        if ($filters['month'] !== '') {
            $query->whereMonth('created_at', (int) $filters['month']);
        }

        if ($filters['search'] !== '') {
            $term = '%' . $filters['search'] . '%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('title', 'like', $term)
                    ->orWhere('root_cause', 'like', $term)
                    ->orWhere('systemic_issue', 'like', $term)
                    ->orWhere('recommendation', 'like', $term)
                    ->orWhere('auditor_notes', 'like', $term)
                    ->orWhereHas('finding', function (Builder $fq) use ($term) {
                        $fq->where('finding', 'like', $term)
                            ->orWhereHas('category', fn (Builder $cq) => $cq->where('name', 'like', $term));
                    })
                    ->orWhereHas('audit', function (Builder $aq) use ($term) {
                        $aq->where('audit_number', 'like', $term)
                            ->orWhere('location', 'like', $term)
                            ->orWhereHas('store', function (Builder $sq) use ($term) {
                                $sq->where('name', 'like', $term)
                                    ->orWhere('code', 'like', $term);
                            });
                    })
                    ->orWhereHas('reporter', fn (Builder $rq) => $rq->where('name', 'like', $term));
            });
        }

        if ($includeCategory && $filters['category'] !== '') {
            $cat = $filters['category'];
            $query->where(function (Builder $q) use ($cat) {
                $q->where('quality_category', 'like', '%"' . $cat . '"%')
                    ->orWhere('quality_category', 'like', '%' . $cat . '%');
            });
        }

        return $query;
    }

    public function index(Request $request): Response
    {
        $filters = $this->extractFilters($request);

        $records = $this->buildFilteredQuery($request, $filters, true)->get();

        $qualityFindings = $records->map(fn ($qf) => [
            'id'                      => $qf->id,
            'quality_category'        => $qf->quality_categories[0] ?? $qf->quality_category,
            'quality_categories'      => $qf->quality_categories,
            'quality_categories_info' => $qf->quality_categories_info,
            'title'                   => $qf->title,
            'impact_amount'           => (float) $qf->impact_amount,
            'root_cause'              => $qf->root_cause,
            'systemic_issue'          => $qf->systemic_issue,
            'recommendation'          => $qf->recommendation,
            'auditor_notes'           => $qf->auditor_notes,
            'status'                  => $qf->status,
            'reported_by'             => $qf->reporter?->name ?? 'System',
            'created_at'              => $qf->created_at ? $qf->created_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB' : '-',
            'finding'                 => [
                'id'          => $qf->finding?->id,
                'category'    => $qf->finding?->category?->name ?? '-',
                'finding'     => $qf->finding?->finding ?? '-',
                'severity'    => $qf->finding?->severity ?? 'MINOR',
                'status'      => $qf->finding?->status ?? 'OPEN',
                'loss_amount' => (float) ($qf->finding?->loss_amount ?? 0),
            ],
            'audit'            => [
                'id'           => $qf->audit?->id,
                'audit_number' => $qf->audit?->audit_number ?? '-',
                'store_name'   => $qf->audit?->store?->name ?? ($qf->audit?->location ?: '-'),
                'store_code'   => $qf->audit?->store?->code ?? '-',
                'audit_date'   => $qf->audit?->audit_date ? $qf->audit->audit_date->format('d M Y') : '-',
            ],
        ]);

        // Category card counts reflect active role scope + period/search filters (ignoring category itself)
        $statsBase = $this->buildFilteredQuery($request, $filters, false)->get();

        $stats = [
            'total'          => $statsBase->count(),
            'impact_50m'     => $statsBase->filter(fn ($r) => in_array(QualityFinding::CATEGORY_IMPACT_50M, $r->quality_categories, true))->count(),
            'fraud_risk'     => $statsBase->filter(fn ($r) => in_array(QualityFinding::CATEGORY_FRAUD_RISK, $r->quality_categories, true))->count(),
            'system_control' => $statsBase->filter(fn ($r) => in_array(QualityFinding::CATEGORY_SYSTEM_CONTROL, $r->quality_categories, true))->count(),
            'org_structure'  => $statsBase->filter(fn ($r) => in_array(QualityFinding::CATEGORY_ORG_STRUCTURE, $r->quality_categories, true))->count(),
            'total_impact'   => (float) $statsBase->sum(fn ($r) => (float) ($r->impact_amount ?: $r->finding?->loss_amount ?: 0)),
        ];

        $currentYear = (int) Carbon::now('Asia/Jakarta')->year;
        $yearRecords = QualityFinding::query()
            ->whereNotNull('created_at')
            ->pluck('created_at')
            ->map(fn ($dt) => (int) Carbon::parse($dt)->timezone('Asia/Jakarta')->year);

        $availableYears = $yearRecords
            ->push($currentYear)
            ->filter(fn ($y) => $y >= 2020)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return Inertia::render('Auditor/FindingQualities/Index', [
            'qualityFindings'  => $qualityFindings,
            'stats'            => $stats,
            'categories'       => QualityFinding::categories(),
            'selectedCategory' => $filters['category'],
            'filters'          => $filters,
            'availableYears'   => $availableYears,
            'routePrefix'      => $this->getRoutePrefix($request),
        ]);
    }

    public function exportExcel(Request $request, QualityFindingExcelExportService $exporter): StreamedResponse
    {
        $filters = $this->extractFilters($request);
        $records = $this->buildFilteredQuery($request, $filters, true)->get();

        return $exporter->export($records, $filters);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $isAuditorOnly = $user->isAuditor() && ! $user->isAdmin() && ! $user->isCoordinator() && ! $user->isChief() && ! $user->isAsmen();

        // Get findings from audits assigned to this auditor (or all if admin/coordinator)
        // Allow findings that don't have quality reports yet.
        // If a specific finding_id is preselected, always include it (even if closed)
        $preselectedFindingId = $request->query('finding_id');

        $findingsQuery = Finding::with(['audit.store', 'category'])
            ->whereDoesntHave('qualityReport')
            ->orderBy('id', 'desc');

        if ($isAuditorOnly) {
            $findingsQuery->whereHas('audit', function ($q) use ($user) {
                $q->forAuditor($user->id);
            });
        }

        // If a specific finding is requested via query param, ensure it's in the list
        if ($preselectedFindingId) {
            $preselectedFinding = Finding::with(['audit.store', 'category'])->find($preselectedFindingId);
        } else {
            $preselectedFinding = null;
        }

        $findingsList = $findingsQuery->get();

        // If preselected finding exists and isn't already in list, prepend it
        if ($preselectedFinding && ! $findingsList->contains('id', $preselectedFinding->id)) {
            $findingsList->prepend($preselectedFinding);
        }

        $findings = $findingsList->map(function ($f) {
            $auditNum = $f->audit?->audit_number ?? '-';
            $storeName = $f->audit?->store?->name ?? ($f->audit?->location ?: 'Unit/Store');
            $storeCode = $f->audit?->store?->code ?? '-';
            $catName = $f->category?->name ?? 'General';
            $findingText = $f->finding ?? '-';

            return [
                'id'           => $f->id,
                'audit_id'     => $f->audit_id,
                'audit_number' => $auditNum,
                'store_name'   => $storeName,
                'store_code'   => $storeCode,
                'category'     => $catName,
                'finding'      => $findingText,
                'severity'     => $f->severity ?? 'MINOR',
                'loss_amount'  => (float) ($f->loss_amount ?? 0),
                'display_label'=> "[{$auditNum}] {$storeName} - #{$f->id} {$catName} ({$findingText})",
            ];
        });

        return Inertia::render('Auditor/FindingQualities/Create', [
            'findings'         => $findings,
            'categories'       => QualityFinding::categories(),
            'preselectedAudit' => $request->query('audit_id'),
            'preselectedFinding' => $preselectedFindingId,
            'routePrefix'      => $this->getRoutePrefix($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Support both quality_categories (array) and legacy quality_category (string or array)
        $categoriesInput = $request->input('quality_categories', $request->input('quality_category'));
        if (is_string($categoriesInput)) {
            $categoriesInput = [$categoriesInput];
        }
        $request->merge(['quality_categories' => $categoriesInput]);

        $validated = $request->validate([
            'finding_id'           => 'required|exists:findings,id|unique:quality_findings,finding_id',
            'quality_categories'   => 'required|array|min:1',
            'quality_categories.*' => 'in:impact_50m,fraud_risk,system_control,org_structure',
            'title'                => 'required|string|max:255',
            'impact_amount'        => 'nullable|numeric|min:0',
            'root_cause'           => 'required|string',
            'systemic_issue'       => 'nullable|string',
            'recommendation'       => 'required|string',
            'auditor_notes'        => 'nullable|string',
        ], [
            'quality_categories.required' => 'Pilih minimal satu kategori target Finding Quality.',
            'quality_categories.min'      => 'Pilih minimal satu kategori target Finding Quality.',
        ]);

        $finding = Finding::findOrFail($validated['finding_id']);
        $this->authorize('update', $finding);

        $qualityFinding = QualityFinding::create([
            'finding_id'       => $validated['finding_id'],
            'audit_id'         => $finding->audit_id,
            'quality_category' => $validated['quality_categories'],
            'title'            => $validated['title'],
            'impact_amount'    => $validated['impact_amount'] ?? null,
            'root_cause'       => $validated['root_cause'],
            'systemic_issue'   => $validated['systemic_issue'] ?? null,
            'recommendation'   => $validated['recommendation'],
            'auditor_notes'    => $validated['auditor_notes'] ?? null,
            'reported_by'      => $request->user()->id,
            'status'           => 'REPORTED',
        ]);

        $routePrefix = $this->getRoutePrefix($request);

        return redirect()->route($routePrefix . 'finding-qualities.show', $qualityFinding)
            ->with('success', 'Data saved! Report Finding Quality berhasil dibuat.');
    }

    public function show(Request $request, QualityFinding $findingQuality): Response
    {
        $findingQuality->load([
            'finding.category',
            'finding.sop',
            'finding.actionPlan',
            'audit.store',
            'audit.auditor',
            'reporter',
        ]);

        return Inertia::render('Auditor/FindingQualities/Show', [
            'qualityFinding' => [
                'id'                      => $findingQuality->id,
                'quality_category'        => $findingQuality->quality_categories[0] ?? '',
                'quality_categories'      => $findingQuality->quality_categories,
                'quality_categories_info' => $findingQuality->quality_categories_info,
                'title'                   => $findingQuality->title,
                'impact_amount'           => (float) ($findingQuality->impact_amount ?? 0),
                'root_cause'              => $findingQuality->root_cause ?? '-',
                'systemic_issue'          => $findingQuality->systemic_issue ?? '-',
                'recommendation'          => $findingQuality->recommendation ?? '-',
                'auditor_notes'           => $findingQuality->auditor_notes,
                'status'                  => $findingQuality->status ?? 'REPORTED',
                'reported_by'             => $findingQuality->reporter?->name ?? 'System',
                'created_at'              => $findingQuality->created_at ? $findingQuality->created_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB' : '-',
                'categories_info'         => QualityFinding::categories()[$findingQuality->quality_categories[0] ?? ''] ?? [],
                'finding'          => [
                    'id'               => $findingQuality->finding?->id,
                    'category'         => $findingQuality->finding?->category?->name ?? '-',
                    'sop'              => $findingQuality->finding?->sop ? "{$findingQuality->finding->sop->code} - {$findingQuality->finding->sop->title}" : '-',
                    'finding'          => $findingQuality->finding?->finding ?? '-',
                    'severity'         => $findingQuality->finding?->severity ?? 'MINOR',
                    'status'           => $findingQuality->finding?->status ?? 'OPEN',
                    'loss_amount'      => (float) ($findingQuality->finding?->loss_amount ?? 0),
                    'auditor_opinion'  => $findingQuality->finding?->auditor_opinion ?? '-',
                    'recommendation'   => $findingQuality->finding?->recommendation ?? '-',
                ],
                'audit'            => [
                    'id'           => $findingQuality->audit?->id,
                    'audit_number' => $findingQuality->audit?->audit_number ?? '-',
                    'store_name'   => $findingQuality->audit?->store?->name ?? ($findingQuality->audit?->location ?: '-'),
                    'store_code'   => $findingQuality->audit?->store?->code ?? '-',
                    'store_area'   => $findingQuality->audit?->store?->area ?? '-',
                    'audit_date'   => $findingQuality->audit?->audit_date ? $findingQuality->audit->audit_date->format('d M Y') : '-',
                    'lead_auditor' => $findingQuality->audit?->auditor?->name ?? '-',
                ],
            ],
            'categories' => QualityFinding::categories(),
            'routePrefix' => $this->getRoutePrefix($request),
        ]);
    }

    public function destroy(Request $request, QualityFinding $findingQuality): RedirectResponse
    {
        $findingQuality->delete();

        $routePrefix = $this->getRoutePrefix($request);

        return redirect()->route($routePrefix . 'finding-qualities.index')
            ->with('success', 'Report Finding Quality berhasil dihapus.');
    }
}
