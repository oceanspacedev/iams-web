<?php

namespace App\Services;

use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\Finding;
use App\Models\Store;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DashboardAnalyticsService
{
    public const UNSET_ENTITY = '__UNSET__';

    /**
     * Parse and sanitize dashboard filter inputs from the HTTP request.
     *
     * @return array{period: ?string, month: ?int, year: ?int, date_from: ?string, date_to: ?string, category_id: ?int, business_entity: ?string, status: ?string}
     */
    public function parseFilters(Request $request): array
    {
        $dateFrom = $this->normalizeDateInput((string) $request->query('date_from', ''));
        $dateTo = $this->normalizeDateInput((string) $request->query('date_to', ''));
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $period = trim((string) $request->query('period', ''));
        if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
            $period = null;
        }

        $monthRaw = $request->query('month');
        $month = (is_numeric($monthRaw) && (int) $monthRaw >= 1 && (int) $monthRaw <= 12)
            ? (int) $monthRaw
            : null;

        $yearRaw = $request->query('year');
        $year = (is_numeric($yearRaw) && (int) $yearRaw >= 2000 && (int) $yearRaw <= 2100)
            ? (int) $yearRaw
            : null;

        if ($dateFrom !== null || $dateTo !== null) {
            $period = null;
            $month = null;
            $year = null;
        } elseif ($period !== null && $month === null && $year === null) {
            [$pYear, $pMonth] = array_map('intval', explode('-', $period));
            if ($pMonth >= 1 && $pMonth <= 12) {
                $year = $pYear;
                $month = $pMonth;
            }
        }

        if ($year !== null && $month !== null) {
            $period = sprintf('%04d-%02d', $year, $month);
        } else {
            $period = null;
        }

        $categoryRaw = $request->query('category_id');
        $categoryId = (is_numeric($categoryRaw) && (int) $categoryRaw > 0) ? (int) $categoryRaw : null;

        $allowedCategoryIds = $request->user()?->monitoredCategoryIds() ?? [];
        if (!empty($allowedCategoryIds)) {
            if ($categoryId !== null && !in_array($categoryId, $allowedCategoryIds, true)) {
                $categoryId = null;
            }
            if ($categoryId === null && count($allowedCategoryIds) === 1) {
                $categoryId = $allowedCategoryIds[0];
            }
        }

        $entity = trim((string) $request->query('business_entity', ''));
        $businessEntity = $entity !== '' ? $entity : null;

        $allowedStatuses = [
            Finding::STATUS_OPEN,
            Finding::STATUS_IN_PROGRESS,
            Finding::STATUS_WAITING_VERIFICATION,
            Finding::STATUS_VERIFIED,
            Finding::STATUS_CLOSED,
            'PROGRESS',
            'REVIEW',
            'OVERDUE',
            'UNCLOSED',
        ];
        $statusRaw = trim((string) $request->query('status', ''));
        $statusList = array_values(array_unique(array_filter(
            array_map(fn ($s) => strtoupper(trim($s)), explode(',', $statusRaw)),
            fn ($s) => in_array($s, $allowedStatuses, true)
        )));
        $status = !empty($statusList) ? implode(',', $statusList) : null;

        return [
            'period'               => $period,
            'month'                => $month,
            'year'                 => $year,
            'date_from'            => $dateFrom,
            'date_to'              => $dateTo,
            'category_id'          => $categoryId,
            'allowed_category_ids' => $allowedCategoryIds,
            'business_entity'      => $businessEntity,
            'status'               => $status,
        ];
    }

    /**
     * Build the base Finding query matching date range or period/month/year, category, business entity, and status filters.
     *
     * @param  array{period: ?string, month?: ?int, year?: ?int, date_from?: ?string, date_to?: ?string, category_id: ?int, business_entity: ?string, status: ?string}  $filters
     */
    public function findingQuery(array $filters, bool $applyStatus = true): Builder
    {
        $query = Finding::query();

        if (
            !empty($filters['date_from'])
            || !empty($filters['date_to'])
            || !empty($filters['period'])
            || !empty($filters['year'])
            || !empty($filters['month'])
        ) {
            $query->whereHas('audit', fn ($q) => $this->applyDateFilter($q, $filters));
        }

        if ($filters['category_id']) {
            $catId = $filters['category_id'];
            $query->where(function ($sub) use ($catId) {
                $sub->where('findings.category_id', $catId)
                    ->orWhereHas('audit', fn ($aq) => $aq->where('category_id', $catId));
            });
        } elseif (!empty($filters['allowed_category_ids'])) {
            $query->forCategories($filters['allowed_category_ids']);
        }

        if ($filters['business_entity']) {
            $entity = $filters['business_entity'];
            $query->whereHas('audit.store', function ($sq) use ($entity) {
                if ($entity === self::UNSET_ENTITY) {
                    $sq->whereNull('business_entity')->orWhere('business_entity', '');
                } else {
                    $sq->where(function ($eq) use ($entity) {
                        $eq->where('business_entity', $entity)
                            ->orWhere('business_entity', 'like', $entity . ',%')
                            ->orWhere('business_entity', 'like', '%, ' . $entity)
                            ->orWhere('business_entity', 'like', '%,' . $entity)
                            ->orWhere('business_entity', 'like', '%, ' . $entity . ',%')
                            ->orWhere('business_entity', 'like', '%,' . $entity . ',%');
                    });
                }
            });
        }

        if ($applyStatus && !empty($filters['status'])) {
            $statuses = array_values(array_filter(array_map('trim', explode(',', (string) $filters['status']))));
            if (count($statuses) > 0) {
                $query->where(function ($outer) use ($statuses) {
                    foreach ($statuses as $st) {
                        $outer->orWhere(function ($sub) use ($st) {
                            if ($st === 'PROGRESS') {
                                $sub->whereIn('findings.status', [
                                    Finding::STATUS_IN_PROGRESS,
                                    Finding::STATUS_WAITING_VERIFICATION,
                                    Finding::STATUS_VERIFIED,
                                ]);
                            } elseif ($st === 'OVERDUE') {
                                $sub->overdue();
                            } elseif ($st === 'UNCLOSED') {
                                $sub->where('findings.status', '!=', Finding::STATUS_CLOSED);
                            } elseif ($st === 'REVIEW') {
                                $sub->where(function ($rq) {
                                    $rq->where('findings.status', Finding::STATUS_WAITING_VERIFICATION)
                                        ->orWhere(function ($sq) {
                                            $sq->where('findings.is_severity_locked', false)
                                                ->where('findings.status', '!=', Finding::STATUS_CLOSED);
                                        });
                                });
                            } else {
                                $sub->where('findings.status', $st);
                            }
                        });
                    }
                });
            }
        }

        return $query;
    }

    /**
     * Build the filtered Audit query matching period/month/year, category, and business entity.
     *
     * @param  array{period: ?string, month?: ?int, year?: ?int, category_id: ?int, business_entity: ?string, status: ?string}  $filters
     */
    public function auditQuery(array $filters): Builder
    {
        $query = Audit::query();

        $this->applyDateFilter($query, $filters);

        if ($filters['category_id']) {
            $query->where('category_id', $filters['category_id']);
        } elseif (!empty($filters['allowed_category_ids'])) {
            $query->whereIn('category_id', $filters['allowed_category_ids']);
        }

        if ($filters['business_entity']) {
            $entity = $filters['business_entity'];
            $query->whereHas('store', function ($sq) use ($entity) {
                if ($entity === self::UNSET_ENTITY) {
                    $sq->whereNull('business_entity')->orWhere('business_entity', '');
                } else {
                    $sq->where(function ($eq) use ($entity) {
                        $eq->where('business_entity', $entity)
                            ->orWhere('business_entity', 'like', $entity . ',%')
                            ->orWhere('business_entity', 'like', '%, ' . $entity)
                            ->orWhere('business_entity', 'like', '%,' . $entity)
                            ->orWhere('business_entity', 'like', '%, ' . $entity . ',%')
                            ->orWhere('business_entity', 'like', '%,' . $entity . ',%');
                    });
                }
            });
        }

        return $query;
    }

    /**
     * Build the full props payload for Admin and Coordinator executive dashboards.
     */
    public function dashboardPayload(Request $request): array
    {
        $filters = $this->parseFilters($request);

        $auditBase = $this->auditQuery($filters);
        $totalAudits = (clone $auditBase)->count();
        $activeAudits = (clone $auditBase)->whereIn('status', ['PLANNED', 'IN_PROGRESS'])->count();

        $findingBase = $this->findingQuery($filters, true);
        $totalFindings = (clone $findingBase)->count();
        $openFindings = (clone $findingBase)->where('findings.status', Finding::STATUS_OPEN)->count();
        $inProgressFindings = (clone $findingBase)->where('findings.status', Finding::STATUS_IN_PROGRESS)->count();
        $waitingVerification = (clone $findingBase)->where('findings.status', Finding::STATUS_WAITING_VERIFICATION)->count();
        $verifiedFindings = (clone $findingBase)->where('findings.status', Finding::STATUS_VERIFIED)->count();
        $closedFindings = (clone $findingBase)->where('findings.status', Finding::STATUS_CLOSED)->count();
        $closedOnTime = (clone $findingBase)->closedOnTime()->count();
        $closedOverdue = (clone $findingBase)->closedOverdue()->count();
        $overdueFindings = (clone $findingBase)->overdue()->count();
        $totalLossAmount = (float) ((clone $findingBase)->sum('loss_amount') ?? 0);
        $totalSurplusAmount = (float) ((clone $findingBase)->sum('surplus_amount') ?? 0);
        $closingRate = $totalFindings > 0 ? (int) round(($closedFindings / $totalFindings) * 100) : 0;

        // Fetch filtered findings once for entity chart & follow-up list
        $allFiltered = (clone $findingBase)
            ->with(['audit.store', 'audit.category', 'category', 'actionPlan'])
            ->orderByDesc('created_at')
            ->get();

        $today = now()->startOfDay();

        // Group by Business Entity for the vertical bar diagram
        // Note: When a specific business_entity is selected, keep other entities visible for easy switching
        $entitySourceFindings = $filters['business_entity']
            ? $this->findingQuery([...$filters, 'business_entity' => null], true)
                ->with(['audit.store', 'actionPlan'])
                ->get()
            : $allFiltered;

        $byEntity = $entitySourceFindings
            ->groupBy(function (Finding $f) {
                $entity = trim((string) ($f->audit?->store?->business_entity ?? ''));
                return $entity !== '' ? $entity : 'Belum Diisi';
            })
            ->map(function ($items, string $entityName) use ($today) {
                $open = 0;
                $progress = 0;
                $closed = 0;
                $overdue = 0;

                foreach ($items as $f) {
                    if ($f->status === Finding::STATUS_CLOSED) {
                        $closed++;
                    } elseif ($f->status === Finding::STATUS_OPEN) {
                        $open++;
                    } else {
                        $progress++;
                    }

                    if ($this->isFindingOverdue($f, $today)) {
                        $overdue++;
                    }
                }

                return [
                    'name'     => $entityName,
                    'value'    => $entityName === 'Belum Diisi' ? self::UNSET_ENTITY : $entityName,
                    'total'    => $items->count(),
                    'open'     => $open,
                    'progress' => $progress,
                    'closed'   => $closed,
                    'overdue'  => $overdue,
                ];
            })
            ->sortBy([['total', 'desc'], ['name', 'asc']])
            ->values()
            ->all();

        // Findings list: when no status filter is chosen, prioritize actionable (non-closed) findings;
        // when a status filter IS chosen (e.g. OPEN, CLOSED, OVERDUE), show those exact findings.
        $listSource = $filters['status']
            ? $allFiltered
            : $allFiltered->filter(fn (Finding $f) => $f->status !== Finding::STATUS_CLOSED);

        $followUpFindings = $listSource
            ->map(function (Finding $f) use ($today) {
                $deadline = $f->actionPlan?->deadline ? Carbon::parse($f->actionPlan->deadline)->startOfDay() : null;
                $daysRemaining = $deadline ? (int) $today->diffInDays($deadline, false) : null;
                $isOverdue = $this->isFindingOverdue($f, $today);
                $entity = trim((string) ($f->audit?->store?->business_entity ?? ''));

                return [
                    'id'              => $f->id,
                    'audit_id'        => $f->audit_id,
                    'audit_number'    => $f->audit?->audit_number ?? '—',
                    'audit_date'      => $f->audit?->audit_date?->format('d M Y') ?? '—',
                    'store_name'      => $f->audit?->store?->name ?? '—',
                    'business_entity' => $entity !== '' ? $entity : 'Belum Diisi',
                    'category_name'   => $f->category?->name ?? $f->audit?->category?->name ?? '—',
                    'finding'         => Str::limit($f->finding, 120),
                    'severity'           => $f->severity,
                    'is_severity_locked' => (bool) $f->is_severity_locked,
                    'status'             => $f->status,
                    'deadline'        => $deadline?->format('d M Y'),
                    'days_remaining'  => $daysRemaining,
                    'is_overdue'      => $isOverdue,
                    'loss_amount'     => (float) ($f->loss_amount ?? 0),
                    'surplus_amount'  => (float) ($f->surplus_amount ?? 0),
                ];
            })
            ->sortBy([
                ['is_overdue', 'desc'],
                fn ($a, $b) => ($a['days_remaining'] ?? 99999) <=> ($b['days_remaining'] ?? 99999),
            ])
            ->values()
            ->all();

        // Recent audits matching period/category/entity
        $recentAudits = (clone $auditBase)
            ->with(['store', 'auditor', 'category'])
            ->withCount('findings')
            ->orderByDesc('audit_date')
            ->limit(5)
            ->get()
            ->map(fn ($audit) => [
                'id'              => $audit->id,
                'audit_number'    => $audit->audit_number,
                'store'           => $audit->store?->name ?? '—',
                'business_entity' => $audit->store?->business_entity ?: '—',
                'category'        => $audit->category?->name ?? '—',
                'auditor'         => $audit->auditor?->name ?? '—',
                'audit_date'      => $audit->audit_date?->format('d M Y') ?? '—',
                'status'          => $audit->status,
                'findings_count'  => $audit->findings_count,
            ])
            ->all();

        // Filter dropdown options (split comma-separated multi-select entities cleanly)
        $rawEntities = Store::query()
            ->whereNotNull('business_entity')
            ->where('business_entity', '!=', '')
            ->pluck('business_entity');

        $entities = $rawEntities
            ->flatMap(fn ($raw) => array_filter(array_map('trim', explode(',', (string) $raw))))
            ->unique()
            ->sort()
            ->values()
            ->all();

        $hasUnsetEntity = Store::query()
            ->where(fn ($q) => $q->whereNull('business_entity')->orWhere('business_entity', ''))
            ->whereHas('audits.findings')
            ->exists();

        if ($hasUnsetEntity) {
            $entities[] = ['value' => self::UNSET_ENTITY, 'label' => 'Belum Diisi'];
        }

        $entityOptions = collect($entities)->map(function ($item) {
            if (is_array($item)) {
                return $item;
            }
            return ['value' => $item, 'label' => $item];
        })->all();

        $availableYears = Audit::query()
            ->whereNotNull('audit_date')
            ->pluck('audit_date')
            ->map(fn ($d) => (int) Carbon::parse($d)->format('Y'))
            ->push((int) now()->format('Y'))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return [
            'filters' => [
                'period'          => $filters['period'] ?? '',
                'month'           => $filters['month'] ? (string) $filters['month'] : '',
                'year'            => $filters['year'] ? (string) $filters['year'] : '',
                'date_from'       => $filters['date_from'] ?? '',
                'date_to'         => $filters['date_to'] ?? '',
                'category_id'     => $filters['category_id'] ? (string) $filters['category_id'] : '',
                'business_entity' => $filters['business_entity'] ?? '',
                'status'          => $filters['status'] ?? '',
            ],
            'filter_options' => [
                'periods'    => FindingRecapExcelService::availablePeriods(),
                'years'      => $availableYears,
                'categories' => AuditCategory::active()
                    ->when($request->user()?->monitoredCategoryIds(), fn ($q, $catIds) => $q->whereIn('id', $catIds))
                    ->orderBy('name')
                    ->get(['id', 'name']),
                'entities'   => $entityOptions,
            ],
            'stats' => [
                'total_audits'         => $totalAudits,
                'active_audits'        => $activeAudits,
                'total_findings'       => $totalFindings,
                'open_findings'        => $openFindings,
                'in_progress_findings' => $inProgressFindings,
                'waiting_verification' => $waitingVerification,
                'verified_findings'    => $verifiedFindings,
                'closed_findings'      => $closedFindings,
                'closed_on_time'       => $closedOnTime,
                'closed_overdue'       => $closedOverdue,
                'overdue_findings'     => $overdueFindings,
                'closing_rate'         => $closingRate,
                'total_loss_amount'    => $totalLossAmount,
                'total_surplus_amount' => $totalSurplusAmount,
            ],
            'by_entity'          => $byEntity,
            'follow_up_findings' => $followUpFindings,
            'recent_audits'      => $recentAudits,
        ];
    }

    private function applyDateFilter(Builder $query, array $filters): void
    {
        if (!empty($filters['date_from']) || !empty($filters['date_to'])) {
            if (!empty($filters['date_from'])) {
                $query->whereDate('audit_date', '>=', $filters['date_from']);
            }
            if (!empty($filters['date_to'])) {
                $query->whereDate('audit_date', '<=', $filters['date_to']);
            }
            return;
        }

        if (!empty($filters['period'])) {
            $start = Carbon::createFromFormat('Y-m-d', $filters['period'] . '-01')->startOfDay();
            $end = $start->copy()->endOfMonth();
            $query->whereBetween('audit_date', [$start->toDateString(), $end->toDateString()]);
            return;
        }

        if (!empty($filters['year'])) {
            $query->whereYear('audit_date', (int) $filters['year']);
        }

        if (!empty($filters['month'])) {
            $query->whereMonth('audit_date', (int) $filters['month']);
        }
    }

    private function normalizeDateInput(string $raw): ?string
    {
        $clean = trim($raw);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $clean)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function isFindingOverdue(Finding $f, Carbon $today): bool
    {
        if (in_array($f->status, [Finding::STATUS_CLOSED, Finding::STATUS_VERIFIED], true)) {
            return false;
        }
        if ($f->isWithoutDeadline()) {
            return false;
        }
        $ap = $f->actionPlan;
        if (!$ap || !$ap->deadline || $ap->status === 'COMPLETED') {
            return false;
        }

        return Carbon::parse($ap->deadline)->startOfDay()->lt($today);
    }
}
