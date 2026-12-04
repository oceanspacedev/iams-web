<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\Finding;
use App\Models\Store;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

use App\Services\FindingRecapExcelService;
use App\Services\ReportExportService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        protected ReportExportService $exportService
    ) {}

    public function index(Request $request): Response
    {
        $categoryId = $request->query('category_id');

        $baseFindingQuery = function () use ($categoryId) {
            $q = Finding::query();
            if ($categoryId && $categoryId !== 'all') {
                $q->where(function ($sub) use ($categoryId) {
                    $sub->where('category_id', $categoryId)
                        ->orWhereHas('audit', fn ($aq) => $aq->where('category_id', $categoryId));
                });
            }
            return $q;
        };

        // 1. Finding counts by Severity
        $bySeverity = [
            'MAJOR'      => $baseFindingQuery()->whereIn('severity', ['MAJOR', 'CRITICAL'])->count(),
            'MEDIUM'     => $baseFindingQuery()->where('severity', 'MEDIUM')->count(),
            'MINOR'      => $baseFindingQuery()->whereIn('severity', ['MINOR', 'OBSERVATION'])->count(),
            'CONTINUOUS' => $baseFindingQuery()->where('severity', 'CONTINUOUS')->count(),
            'KESESUAIAN' => $baseFindingQuery()->where('severity', 'KESESUAIAN')->count(),
        ];

        // 2. Finding counts by Category
        $byCategory = AuditCategory::withCount('findings')
            ->get()
            ->map(fn ($cat) => [
                'id'            => $cat->id,
                'name'          => $cat->name,
                'count'         => $cat->findings_count,
                'total_loss'    => (float) $cat->findings()->sum('loss_amount'),
                'total_surplus' => (float) $cat->findings()->sum('surplus_amount'),
            ]);

        // 3. Loss amount by Store
        $storeLosses = Store::with(['audits.findings'])
            ->get()
            ->map(function ($store) use ($categoryId) {
                $findingQ = Finding::whereHas('audit', fn ($q) => $q->where('store_id', $store->id));
                if ($categoryId && $categoryId !== 'all') {
                    $findingQ->where(function ($sub) use ($categoryId) {
                        $sub->where('category_id', $categoryId)
                            ->orWhereHas('audit', fn ($aq) => $aq->where('category_id', $categoryId));
                    });
                }
                $totalLoss = $findingQ->sum('loss_amount');
                $totalSurplus = $findingQ->sum('surplus_amount');
                $totalFindings = $findingQ->count();
                return [
                    'store_code'     => $store->code,
                    'store_name'     => $store->name,
                    'area'           => $store->area,
                    'total_audits'   => $store->audits->count(),
                    'total_findings' => $totalFindings,
                    'total_loss'     => (float) $totalLoss,
                    'total_surplus'  => (float) $totalSurplus,
                ];
            })
            ->sortByDesc('total_loss')
            ->values();

        // 4. Overall status breakdown
        $byStatus = [
            'OPEN'                 => $baseFindingQuery()->where('status', 'OPEN')->count(),
            'IN_PROGRESS'          => $baseFindingQuery()->where('status', 'IN_PROGRESS')->count(),
            'WAITING_VERIFICATION' => $baseFindingQuery()->where('status', 'WAITING_VERIFICATION')->count(),
            'VERIFIED'             => $baseFindingQuery()->where('status', 'VERIFIED')->count(),
            'CLOSED'               => $baseFindingQuery()->where('status', 'CLOSED')->count(),
        ];

        $totalFindings = $baseFindingQuery()->count();
        $targetFindings = (clone $baseFindingQuery())->whereNotIn('severity', Finding::NON_SLA_SEVERITIES)->count();
        $closedTargetFindings = (clone $baseFindingQuery())->whereNotIn('severity', Finding::NON_SLA_SEVERITIES)->where('status', 'CLOSED')->count();
        $closedFindings = $baseFindingQuery()->where('status', 'CLOSED')->count();
        $closedOnTime = $baseFindingQuery()->closedOnTime()->count();
        $closedOverdue = $baseFindingQuery()->closedOverdue()->count();
        $completionRate = $targetFindings > 0 ? round(($closedTargetFindings / $targetFindings) * 100, 1) : 0;

        $categories = AuditCategory::active()->orderBy('id')->get(['id', 'name']);

        return Inertia::render('Admin/Reports/Index', [
            'by_severity'       => $bySeverity,
            'by_category'       => $byCategory,
            'store_losses'      => $storeLosses,
            'by_status'         => $byStatus,
            'total_loss'        => (float) ($baseFindingQuery()->sum('loss_amount') ?? 0),
            'total_surplus'     => (float) ($baseFindingQuery()->sum('surplus_amount') ?? 0),
            'total_findings'    => $totalFindings,
            'completion_rate'   => $completionRate,
            'closed_on_time'    => $closedOnTime,
            'closed_overdue'    => $closedOverdue,
            'categories'        => $categories,
            'selected_category' => $categoryId ? (string) $categoryId : 'all',
            'years'             => FindingRecapExcelService::availableYears(),
        ]);
    }

    public function exportFindings(Request $request): StreamedResponse
    {
        return $this->exportService->exportFindings($request->query('category_id'));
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
        return $this->exportService->exportStores($request->query('category_id'));
    }

    public function exportSummary(Request $request): StreamedResponse
    {
        return $this->exportService->exportSummary($request->query('category_id'));
    }
}
