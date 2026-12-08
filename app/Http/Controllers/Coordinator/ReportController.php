<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\AuditCategory;
use App\Models\Finding;
use App\Models\Store;
use App\Services\FindingRecapExcelService;
use App\Services\ReportExportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        protected ReportExportService $exportService
    ) {}

    public function index(Request $request): Response
    {
        $monitoredCatIds = $request->user()?->monitoredCategoryIds() ?? [];
        $requestedCatId = $request->query('category_id');

        if (!empty($monitoredCatIds)) {
            $isValidRequested = is_numeric($requestedCatId) && in_array((int) $requestedCatId, $monitoredCatIds, true);
            $activeCategoryIds = $isValidRequested ? [(int) $requestedCatId] : $monitoredCatIds;
            $selectedCategory = $isValidRequested
                ? (string) $requestedCatId
                : (count($monitoredCatIds) === 1 ? (string) $monitoredCatIds[0] : 'all');
        } else {
            $isValidRequested = is_numeric($requestedCatId);
            $activeCategoryIds = $isValidRequested ? [(int) $requestedCatId] : [];
            $selectedCategory = $isValidRequested ? (string) $requestedCatId : 'all';
        }

        $baseFindingQuery = function () use ($activeCategoryIds) {
            return Finding::query()
                ->when(!empty($activeCategoryIds), fn ($q) => $q->forCategories($activeCategoryIds));
        };

        $bySeverity = [
            'MAJOR'      => $baseFindingQuery()->whereIn('severity', ['MAJOR', 'CRITICAL'])->count(),
            'MEDIUM'     => $baseFindingQuery()->where('severity', 'MEDIUM')->count(),
            'MINOR'      => $baseFindingQuery()->whereIn('severity', ['MINOR', 'OBSERVATION'])->count(),
            'CONTINUOUS' => $baseFindingQuery()->where('severity', 'CONTINUOUS')->count(),
            'KESESUAIAN' => $baseFindingQuery()->where('severity', 'KESESUAIAN')->count(),
        ];

        $byStatus = [
            'OPEN'                 => $baseFindingQuery()->where('status', Finding::STATUS_OPEN)->count(),
            'IN_PROGRESS'          => $baseFindingQuery()->where('status', Finding::STATUS_IN_PROGRESS)->count(),
            'WAITING_VERIFICATION' => $baseFindingQuery()->where('status', Finding::STATUS_WAITING_VERIFICATION)->count(),
            'VERIFIED'             => $baseFindingQuery()->where('status', Finding::STATUS_VERIFIED)->count(),
            'CLOSED'               => $baseFindingQuery()->where('status', Finding::STATUS_CLOSED)->count(),
        ];

        $byCategory = AuditCategory::active()
            ->when(!empty($monitoredCatIds), fn ($q) => $q->whereIn('id', $monitoredCatIds))
            ->withCount('findings')
            ->get()
            ->map(fn ($cat) => [
                'id'            => $cat->id,
                'name'          => $cat->name,
                'count'         => $cat->findings_count,
                'total_loss'    => (float) $cat->findings()->sum('loss_amount'),
                'total_surplus' => (float) $cat->findings()->sum('surplus_amount'),
            ]);

        $storeLosses = Store::withCount('audits')
            ->get()
            ->map(function ($s) use ($activeCategoryIds) {
                $findingQ = Finding::whereHas('audit', fn ($q) => $q->where('store_id', $s->id))
                    ->when(!empty($activeCategoryIds), fn ($q) => $q->forCategories($activeCategoryIds));
                $totalLoss = $findingQ->sum('loss_amount');
                $totalSurplus = $findingQ->sum('surplus_amount');
                $totalFindings = $findingQ->count();
                return [
                    'store_code'     => $s->code,
                    'store_name'     => $s->name,
                    'area'           => $s->area,
                    'total_audits'   => $s->audits_count,
                    'total_findings' => $totalFindings,
                    'total_loss'     => (float) $totalLoss,
                    'total_surplus'  => (float) $totalSurplus,
                ];
            })
            ->sortByDesc('total_loss')
            ->values();

        $totalFindings = $baseFindingQuery()->count();
        $targetFindings = (clone $baseFindingQuery())->whereNotIn('severity', Finding::NON_SLA_SEVERITIES)->count();
        $closedTargetFindings = (clone $baseFindingQuery())->whereNotIn('severity', Finding::NON_SLA_SEVERITIES)->where('status', Finding::STATUS_CLOSED)->count();
        $closedFindings = $baseFindingQuery()->where('status', Finding::STATUS_CLOSED)->count();
        $closedOnTime = $baseFindingQuery()->closedOnTime()->count();
        $closedOverdue = $baseFindingQuery()->closedOverdue()->count();
        $completionRate = $targetFindings > 0 ? round(($closedTargetFindings / $targetFindings) * 100, 1) : 0;

        $categories = AuditCategory::active()
            ->when(!empty($monitoredCatIds), fn ($q) => $q->whereIn('id', $monitoredCatIds))
            ->orderBy('id')
            ->get(['id', 'name']);

        return Inertia::render('Coordinator/Reports/Index', [
            'by_severity'       => $bySeverity,
            'by_status'         => $byStatus,
            'by_category'       => $byCategory,
            'store_losses'      => $storeLosses,
            'total_loss'        => (float) $baseFindingQuery()->sum('loss_amount'),
            'total_surplus'     => (float) $baseFindingQuery()->sum('surplus_amount'),
            'total_findings'    => $totalFindings,
            'completion_rate'   => $completionRate,
            'closed_on_time'    => $closedOnTime,
            'closed_overdue'    => $closedOverdue,
            'categories'        => $categories,
            'selected_category' => $selectedCategory,
            'years'             => FindingRecapExcelService::availableYears(),
        ]);
    }

    public function exportFindings(Request $request): StreamedResponse
    {
        return $this->exportService->exportFindings($this->resolveExportCategoryId($request));
    }

    /**
     * Excel resume status per bulan (OPEN / ON PROGRES / CLOSED) + sheet rekap temuan per bulan.
     */
    public function exportPeriod(Request $request, FindingRecapExcelService $excel): BinaryFileResponse
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ]);

        return $excel->periodRecap((int) ($validated['year'] ?? now()->year));
    }

    public function exportStores(Request $request): StreamedResponse
    {
        return $this->exportService->exportStores($this->resolveExportCategoryId($request));
    }

    public function exportSummary(Request $request): StreamedResponse
    {
        return $this->exportService->exportSummary($this->resolveExportCategoryId($request));
    }

    private function resolveExportCategoryId(Request $request): ?string
    {
        $monitoredCatIds = $request->user()?->monitoredCategoryIds() ?? [];
        $requested = $request->query('category_id');

        if (!empty($monitoredCatIds)) {
            if (is_numeric($requested) && in_array((int) $requested, $monitoredCatIds, true)) {
                return (string) $requested;
            }
            return count($monitoredCatIds) === 1 ? (string) $monitoredCatIds[0] : null;
        }

        return is_numeric($requested) ? (string) $requested : null;
    }
}
