<?php

namespace App\Services;

use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\AuditDocument;
use App\Models\Bap;
use App\Models\BapNumber;
use App\Models\BusinessEntity;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class BapCheckerRegistryService
{
    /**
     * @return array{
     *     filters: array<string, string>,
     *     records: Collection<int, BapNumber>,
     *     payload: array<string, mixed>
     * }
     */
    public function buildIndexData(Request $request): array
    {
        $this->syncMissingRecords();

        $filters = $this->extractFilters($request);
        $baseRecords = $this->filteredQuery($filters)->get();
        $auditsByNumber = $this->loadAuditsByNumber($baseRecords);
        $coordinatorsByCategory = $this->loadCoordinatorsByCategory();

        $records = $this->applyCoordinatorStatusFilter($baseRecords, $filters['coordinator_status'], $auditsByNumber, $coordinatorsByCategory);

        $totalAllocation = (float) $records->sum(
            fn (BapNumber $r) => $r->nbhItems->sum(fn ($item) => (float) $item->amount)
        );

        $coordMetaById = [];
        foreach ($records as $r) {
            $coordMetaById[$r->id] = $this->resolveCoordinatorMeta($r, $auditsByNumber, $coordinatorsByCategory);
        }

        $coordinatorUnapproved = collect($coordMetaById)
            ->filter(fn (array $m) => in_array($m['status'], ['PENDING', 'NOT_REQUESTED', 'REJECTED'], true))
            ->count();
        $coordinatorPending = collect($coordMetaById)
            ->filter(fn (array $m) => $m['status'] === 'PENDING')
            ->count();
        $coordinatorApproved = collect($coordMetaById)
            ->filter(fn (array $m) => $m['status'] === 'APPROVED')
            ->count();

        $entityBreakdown = $this->buildEntityPeriodBreakdown($records);

        $summary = [
            'total'                  => $records->count(),
            'pending'                => $records->where('status', BapNumber::STATUS_PENDING)->count(),
            'selesai'                => $records->where('status', BapNumber::STATUS_SELESAI)->count(),
            'coordinator_unapproved' => $coordinatorUnapproved,
            'coordinator_pending'    => $coordinatorPending,
            'coordinator_approved'   => $coordinatorApproved,
            'checked_count'          => $records->where('is_checked', true)->count(),
            'synced_count'           => $records->filter(fn ($r) => $r->bap_id || $r->audit_document_id)->count(),
            'total_nominal'          => round((float) $records->sum(fn ($r) => (float) ($r->nominal ?? 0)), 2),
            'total_nbh'              => round((float) collect($entityBreakdown)->sum('nbh_total'), 2),
            'total_nbl'              => round((float) collect($entityBreakdown)->sum('nbl_total'), 2),
            'total_write_off_amount' => round((float) collect($entityBreakdown)->sum('write_off_amount'), 2),
            'total_write_off_count'  => (int) collect($entityBreakdown)->sum('write_off_count'),
            'total_nbh_allocation'   => round($totalAllocation, 2),
            'entity_breakdown'       => $entityBreakdown,
        ];

        $entities = BusinessEntity::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $entityNames = $entities->pluck('name')->values()->all();
        $entityCodes = [];
        foreach ($entities as $ent) {
            $entityCodes[$ent->name] = $ent->letterCode();
        }

        $usedCustomEntities = BapNumber::query()
            ->select(['bank_burden_entity', 'salary_burden_entity', 'primary_business_entity'])
            ->get()
            ->flatMap(fn ($r) => [$r->bank_burden_entity, $r->salary_burden_entity, $r->primary_business_entity])
            ->concat(['CSN', 'RESTO'])
            ->filter(fn ($v) => filled($v))
            ->map(fn ($v) => trim((string) $v))
            ->unique()
            ->values();

        $allBurdenEntities = collect($entityNames)
            ->concat($usedCustomEntities)
            ->unique()
            ->values()
            ->all();

        $maxNumbers = [];
        $rows = BapNumber::withTrashed()
            ->select(['primary_business_entity', 'bap_date', 'bap_number'])
            ->get();

        foreach ($rows as $r) {
            if (!$r->bap_date || !$r->primary_business_entity) {
                continue;
            }
            $yr = Carbon::parse($r->bap_date)->year;
            $key = $r->primary_business_entity . '|' . $yr;
            $num = (int) $r->bap_number;
            if (!isset($maxNumbers[$key]) || $num > $maxNumbers[$key]) {
                $maxNumbers[$key] = $num;
            }
        }

        $stores = Store::active()
            ->orderBy('code')
            ->get(['code', 'name'])
            ->map(fn ($s) => ['code' => $s->code, 'name' => $s->name])
            ->values();

        $picSuggestions = User::query()
            ->orderBy('name')
            ->pluck('name')
            ->filter()
            ->unique()
            ->values();

        $hrdPicSuggestions = BapNumber::query()
            ->whereNotNull('hrd_pic')
            ->where('hrd_pic', '!=', '')
            ->distinct()
            ->pluck('hrd_pic')
            ->concat(['BU NENG', 'PAK SANDY', 'PAK FEBY'])
            ->map(fn ($v) => strtoupper(trim((string) $v)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $periodOptions = BapNumber::query()
            ->whereNotNull('period_label')
            ->where('period_label', '!=', '')
            ->distinct()
            ->pluck('period_label')
            ->concat([
                'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI',
                'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER',
            ])
            ->map(fn ($v) => strtoupper(trim((string) $v)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $bapNumberOptionsQuery = BapNumber::query()->whereNotNull('bap_number');
        if (($filters['audit_category_id'] ?? '') !== '' && is_numeric($filters['audit_category_id'])) {
            $categoryId = (int) $filters['audit_category_id'];
            $bapNumberOptionsQuery->where(function (Builder $q) use ($categoryId) {
                $q->whereHas('auditDocument.audit', fn (Builder $aq) => $aq->where('category_id', $categoryId))
                    ->orWhereHas('bap.audit', fn (Builder $bq) => $bq->where('category_id', $categoryId))
                    ->orWhereIn('formatted_bap_number', Audit::where('category_id', $categoryId)->select('audit_number'));
            });
        }
        $selectedEntities = $this->parseEntityFilter($filters['business_entity'] ?? '');
        if (!empty($selectedEntities)) {
            $bapNumberOptionsQuery->where(function (Builder $outer) use ($selectedEntities) {
                foreach ($selectedEntities as $entity) {
                    $outer->orWhere(function (Builder $q) use ($entity) {
                        $q->where('primary_business_entity', $entity)
                            ->orWhere('bank_burden_entity', $entity)
                            ->orWhereJsonContains('business_entities', $entity);
                    });
                }
            });
        }
        [$optDateFrom, $optDateTo] = $this->resolveDateBounds($filters);
        if ($optDateFrom !== null) {
            $bapNumberOptionsQuery->whereDate('bap_date', '>=', $optDateFrom);
        }
        if ($optDateTo !== null) {
            $bapNumberOptionsQuery->whereDate('bap_date', '<=', $optDateTo);
        }

        $bapNumberOptions = $bapNumberOptionsQuery
            ->distinct()
            ->orderBy('bap_number')
            ->pluck('bap_number')
            ->map(fn ($n) => (string) (int) $n)
            ->values()
            ->all();

        $auditCategories = AuditCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($c) => ['id' => (string) $c->id, 'name' => $c->name])
            ->values()
            ->all();

        $coordinatorOptions = User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'coordinator'))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'phone'])
            ->map(fn (User $u) => [
                'id'        => (int) $u->id,
                'name'      => $u->name,
                'has_phone' => filled($u->phone),
            ])
            ->values()
            ->all();

        return [
            'filters' => $filters,
            'records' => $records,
            'payload' => [
                'items'            => $records->map(fn (BapNumber $item) => $this->serializeItem(
                    $item,
                    $auditsByNumber,
                    $coordMetaById[$item->id] ?? null
                ))->values(),
                'salaryRecap'      => $this->buildSalaryRecap($records),
                'summary'          => $summary,
                'filters'          => $filters,
                'unsyncedBapCount' => 0,
                'options'          => [
                    'auditCategories'   => $auditCategories,
                    'coordinators'      => $coordinatorOptions,
                    'bapNumberOptions'  => $bapNumberOptions,
                    'businessEntities'  => $entityNames,
                    'burdenEntities'    => $allBurdenEntities,
                    'entityCodes'       => $entityCodes,
                    'maxNumbers'        => $maxNumbers,
                    'soResultTypes'     => BapNumber::SO_RESULT_TYPES,
                    'stores'            => $stores,
                    'picSuggestions'    => $picSuggestions,
                    'hrdPicSuggestions' => $hrdPicSuggestions,
                    'periodOptions'     => $periodOptions,
                ],
                'defaultPic'       => $request->user()?->name ?? '',
                'today'            => Carbon::now()->format('Y-m-d'),
                'canManageChecker' => (bool) $request->user()?->hasRole('admin'),
            ],
        ];
    }

    private function syncMissingRecords(): void
    {
        Bap::query()
            ->with(['businessEntity', 'store'])
            ->whereNotIn('id', BapNumber::withTrashed()->whereNotNull('bap_id')->select('bap_id'))
            ->orderBy('bap_date')
            ->orderBy('id')
            ->each(fn (Bap $bap) => BapNumber::syncFromBap($bap));

        AuditDocument::query()
            ->where('document_type', 'BAP')
            ->whereHas('audit')
            ->whereNotIn('id', BapNumber::withTrashed()->whereNotNull('audit_document_id')->select('audit_document_id'))
            ->with(['audit.store', 'audit.auditor', 'audit.findings', 'uploader'])
            ->orderBy('id')
            ->each(fn (AuditDocument $doc) => BapNumber::syncFromAuditDocument($doc));

        // Also auto-sync Audits whose audit_number already uses BAP format (e.g. "408/INTERNAL AUDIT/AF/XII/2026")
        // even if no BAP file was uploaded yet.
        $existingNumbers = BapNumber::withTrashed()
            ->whereNotNull('formatted_bap_number')
            ->pluck('formatted_bap_number')
            ->flip();

        Audit::query()
            ->where(function (Builder $q) {
                $q->where('audit_number', 'like', '%/INTERNAL AUDIT/%')
                    ->orWhere('audit_number', 'like', '%/INTERNALAUDIT/%');
            })
            ->whereDoesntHave('documents', fn (Builder $dq) => $dq->where('document_type', 'BAP'))
            ->whereNotIn('id', Bap::withTrashed()->whereNotNull('audit_id')->select('audit_id'))
            ->with(['store', 'auditor', 'category', 'findings'])
            ->orderBy('id')
            ->each(function (Audit $audit) use ($existingNumbers) {
                $num = trim((string) ($audit->audit_number ?? ''));
                if ($num === '' || isset($existingNumbers[$num])) {
                    return;
                }
                BapNumber::syncFromAudit($audit);
            });

        // Pull latest NBH/NBL totals from My Audit findings for unchecked single-BAP records still at 0
        $zeroNominalRecords = BapNumber::query()
            ->where('is_checked', false)
            ->where('status', '!=', BapNumber::STATUS_SELESAI)
            ->where(function (Builder $q) {
                $q->where('nominal', '<=', 0)
                    ->orWhereNull('nominal')
                    ->orWhere('nbl_amount', '<=', 0)
                    ->orWhereNull('nbl_amount');
            })
            ->with([
                'auditDocument.audit.findings:id,audit_id,loss_amount,surplus_amount,severity',
                'auditDocument.audit.documents:id,audit_id,document_type',
                'bap.audit.findings:id,audit_id,loss_amount,surplus_amount,severity',
                'bap.audit.documents:id,audit_id,document_type',
            ])
            ->get();

        $unlinkedZeroNums = $zeroNominalRecords
            ->filter(fn (BapNumber $r) => !$r->auditDocument?->audit && !$r->bap?->audit && filled($r->formatted_bap_number))
            ->pluck('formatted_bap_number')
            ->unique()
            ->values();

        $auditsForZeroPull = $unlinkedZeroNums->isNotEmpty()
            ? Audit::query()
                ->with([
                    'findings:id,audit_id,loss_amount,surplus_amount,severity',
                    'documents:id,audit_id,document_type',
                ])
                ->whereIn('audit_number', $unlinkedZeroNums->all())
                ->get()
                ->keyBy('audit_number')
            : collect();

        foreach ($zeroNominalRecords as $record) {
            $audit = $record->auditDocument?->audit
                ?: $record->bap?->audit
                ?: ($record->formatted_bap_number ? $auditsForZeroPull->get($record->formatted_bap_number) : null);
            if (!$audit || $audit->findings->isEmpty()) {
                continue;
            }

            $bapDocsCount = $audit->documents->where('document_type', 'BAP')->count();
            if ($bapDocsCount > 1) {
                continue;
            }

            $auditNbh = (float) $audit->findings->sum('loss_amount');
            $auditNbl = (float) $audit->findings->sum('surplus_amount');
            $dirty = false;

            if ((float) ($record->nominal ?? 0) <= 0 && $auditNbh > 0) {
                $record->nominal = $auditNbh;
                $dirty = true;
            }
            if ((float) ($record->nbl_amount ?? 0) <= 0 && $auditNbl > 0) {
                $record->nbl_amount = $auditNbl;
                $dirty = true;
            }
            if ($dirty) {
                $types = is_array($record->so_result_types) ? $record->so_result_types : [];
                if ($auditNbh > 0 && !in_array('NBH', $types, true)) {
                    $types = array_values(array_filter($types, fn ($t) => $t !== 'KESESUAIAN'));
                    $types[] = 'NBH';
                }
                if ($auditNbl > 0 && !in_array('NBL', $types, true)) {
                    $types = array_values(array_filter($types, fn ($t) => $t !== 'KESESUAIAN'));
                    $types[] = 'NBL';
                }
                $record->so_result_types = $types;
                $record->save();
            }
        }

        // Sync receipt_proof from uploaded BAP document in My Audits into BAP register when empty
        BapNumber::query()
            ->whereNotNull('audit_document_id')
            ->where(function (Builder $q) {
                $q->whereNull('receipt_proof')->orWhere('receipt_proof', '');
            })
            ->whereHas('auditDocument', function (Builder $q) {
                $q->whereNotNull('receipt_proof')->where('receipt_proof', '!=', '');
            })
            ->with('auditDocument:id,receipt_proof')
            ->each(function (BapNumber $record) {
                $docProof = trim((string) ($record->auditDocument?->receipt_proof ?? ''));
                if ($docProof !== '') {
                    $record->update(['receipt_proof' => $docProof]);
                }
            });
    }

    /**
     * @return array<string, string>
     */
    public function extractFilters(Request $request): array
    {
        $rawEntity = $request->input('business_entity', '');
        $entityList = is_array($rawEntity)
            ? array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $rawEntity))))
            : $this->parseEntityFilter((string) $rawEntity);

        return [
            'search'             => trim((string) $request->input('search', '')),
            'bap_number'         => trim((string) $request->input('bap_number', '')),
            'audit_category_id'  => trim((string) $request->input('audit_category_id', '')),
            'business_entity'    => implode('||', $entityList),
            'salary_entity'      => trim((string) $request->input('salary_entity', '')),
            'period_label'       => trim((string) $request->input('period_label', '')),
            'date_range'         => $this->normalizeDateRange((string) $request->input('date_range', '')),
            'date_from'          => $this->normalizeDateInput((string) $request->input('date_from', '')),
            'date_to'            => $this->normalizeDateInput((string) $request->input('date_to', '')),
            'status'             => trim((string) $request->input('status', '')),
            'coordinator_status' => $this->normalizeCoordinatorStatus((string) $request->input('coordinator_status', '')),
            'so_result_type'     => trim((string) $request->input('so_result_type', '')),
            'sort_by'            => (string) $request->input('sort_by', 'bap_date'),
            'sort_dir'           => strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc',
        ];
    }

    /**
     * Split multi-entity filter string (`||`-delimited) into clean unique entity names.
     *
     * @return array<int, string>
     */
    public function parseEntityFilter(string $raw): array
    {
        $clean = trim($raw);
        if ($clean === '') {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(fn ($v) => trim($v), explode('||', $clean)),
            fn ($v) => $v !== ''
        )));
    }

    private function normalizeCoordinatorStatus(string $value): string
    {
        $clean = strtoupper(trim($value));

        return in_array($clean, ['UNAPPROVED', 'PENDING', 'NOT_REQUESTED', 'REJECTED', 'APPROVED'], true) ? $clean : '';
    }

    /**
     * Fetch filtered records including coordinator_status post-filtering (used by exports).
     *
     * @param  array<string, string>  $filters
     * @return Collection<int, BapNumber>
     */
    public function getFilteredRecords(array $filters): Collection
    {
        $records = $this->filteredQuery($filters)->get();
        $auditsByNumber = $this->loadAuditsByNumber($records);
        $coordinatorsByCategory = $this->loadCoordinatorsByCategory();

        return $this->applyCoordinatorStatusFilter(
            $records,
            $filters['coordinator_status'] ?? '',
            $auditsByNumber,
            $coordinatorsByCategory
        );
    }

    /**
     * @param  Collection<int, BapNumber>  $records
     * @return Collection<string, Audit>
     */
    public function loadAuditsByNumber(Collection $records): Collection
    {
        $unlinkedNumbers = $records
            ->filter(fn (BapNumber $r) => !$r->auditDocument?->audit && !$r->bap?->audit && filled($r->formatted_bap_number))
            ->pluck('formatted_bap_number')
            ->unique()
            ->values();

        if ($unlinkedNumbers->isEmpty()) {
            return collect();
        }

        return Audit::query()
            ->with([
                'category:id,name',
                'latestClosureRequest.reviewer:id,name',
                'closureCoordinators:id,name',
                'documents' => fn ($q) => $q->where('document_type', 'LHP')
                    ->select(['id', 'audit_id', 'document_type', 'title', 'file_path', 'file_name'])
                    ->latest('id'),
            ])
            ->whereIn('audit_number', $unlinkedNumbers->all())
            ->get()
            ->keyBy('audit_number');
    }

    /**
     * Preload active coordinator names mapped by audit_category_id to avoid N+1 queries.
     *
     * @return array<int, array<int, string>>
     */
    public function loadCoordinatorsByCategory(): array
    {
        $coordinators = User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'coordinator'))
            ->where('is_active', true)
            ->with('auditCategories:id')
            ->orderBy('name')
            ->get(['id', 'name', 'audit_category_id']);

        $byCategory = [];
        foreach ($coordinators as $coord) {
            $catIds = $coord->auditCategories->pluck('id')->all();
            if ($coord->audit_category_id) {
                $catIds[] = (int) $coord->audit_category_id;
            }
            foreach (array_unique($catIds) as $cid) {
                $cid = (int) $cid;
                $byCategory[$cid] ??= [];
                if (!in_array($coord->name, $byCategory[$cid], true)) {
                    $byCategory[$cid][] = $coord->name;
                }
            }
        }

        return $byCategory;
    }

    /**
     * Resolve coordinator approval status & responsible coordinator names for a BAP record.
     *
     * @param  Collection<string, Audit>|null  $auditsByNumber
     * @param  array<int, array<int, string>>|null  $coordinatorsByCategory
     * @return array{status: string, label: string, names: array<int, string>, reviewed_by: ?string, reviewed_at: ?string}
     */
    public function resolveCoordinatorMeta(
        BapNumber $item,
        ?Collection $auditsByNumber = null,
        ?array $coordinatorsByCategory = null
    ): array {
        $linkedAudit = $item->auditDocument?->audit
            ?? $item->bap?->audit
            ?? ($auditsByNumber && filled($item->formatted_bap_number) ? $auditsByNumber->get($item->formatted_bap_number) : null);

        if (!$linkedAudit) {
            return [
                'status'      => 'MANUAL',
                'label'       => '-',
                'names'       => [],
                'reviewed_by' => null,
                'reviewed_at' => null,
            ];
        }

        $closure = $linkedAudit->latestClosureRequest;
        $scheduledNames = $linkedAudit->relationLoaded('closureCoordinators')
            ? $linkedAudit->closureCoordinators->pluck('name')->filter()->values()->all()
            : [];

        $responsibleNames = !empty($scheduledNames)
            ? $scheduledNames
            : ($linkedAudit->category_id && $coordinatorsByCategory !== null
                ? ($coordinatorsByCategory[(int) $linkedAudit->category_id] ?? [])
                : []);

        $reviewedBy = $closure?->reviewer?->name;
        $reviewedAt = $closure?->reviewed_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i');

        if ($linkedAudit->status === 'CLOSED' || $closure?->status === 'APPROVED') {
            return [
                'status'      => 'APPROVED',
                'label'       => 'Approved',
                'names'       => $reviewedBy ? [$reviewedBy] : $responsibleNames,
                'reviewed_by' => $reviewedBy,
                'reviewed_at' => $reviewedAt,
            ];
        }

        if ($closure?->status === 'PENDING') {
            return [
                'status'      => 'PENDING',
                'label'       => 'Menunggu',
                'names'       => $responsibleNames,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ];
        }

        if ($closure?->status === 'REJECTED') {
            return [
                'status'      => 'REJECTED',
                'label'       => 'Dikembalikan',
                'names'       => $reviewedBy ? [$reviewedBy] : $responsibleNames,
                'reviewed_by' => $reviewedBy,
                'reviewed_at' => $reviewedAt,
            ];
        }

        return [
            'status'      => 'NOT_REQUESTED',
            'label'       => 'Belum Diajukan',
            'names'       => $responsibleNames,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ];
    }

    /**
     * @param  Collection<int, BapNumber>  $records
     * @param  Collection<string, Audit>  $auditsByNumber
     * @param  array<int, array<int, string>>  $coordinatorsByCategory
     * @return Collection<int, BapNumber>
     */
    private function applyCoordinatorStatusFilter(
        Collection $records,
        string $coordinatorStatus,
        Collection $auditsByNumber,
        array $coordinatorsByCategory
    ): Collection {
        if ($coordinatorStatus === '') {
            return $records;
        }

        return $records->filter(function (BapNumber $r) use ($coordinatorStatus, $auditsByNumber, $coordinatorsByCategory) {
            $meta = $this->resolveCoordinatorMeta($r, $auditsByNumber, $coordinatorsByCategory);

            if ($coordinatorStatus === 'UNAPPROVED') {
                return in_array($meta['status'], ['PENDING', 'NOT_REQUESTED', 'REJECTED'], true);
            }

            return $meta['status'] === $coordinatorStatus;
        })->values();
    }

    /**
     * Resolve effective [startDate, endDate] bounds in Asia/Jakarta from preset or custom dates.
     *
     * @param  array<string, string>  $filters
     * @return array{0: ?string, 1: ?string}
     */
    public function resolveDateBounds(array $filters): array
    {
        $range = $filters['date_range'] ?? '';
        $today = Carbon::now('Asia/Jakarta')->startOfDay();

        $presetDays = [
            '7d'  => 7,
            '30d' => 30,
            '45d' => 45,
            '90d' => 90,
        ];

        if (isset($presetDays[$range])) {
            return [
                $today->copy()->subDays($presetDays[$range])->toDateString(),
                $today->toDateString(),
            ];
        }

        $from = $this->normalizeDateInput((string) ($filters['date_from'] ?? ''));
        $to = $this->normalizeDateInput((string) ($filters['date_to'] ?? ''));

        if ($from === '' && $to === '') {
            return [null, null];
        }

        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            $from !== '' ? $from : null,
            $to !== '' ? $to : null,
        ];
    }

    private function normalizeDateRange(string $value): string
    {
        $clean = strtolower(trim($value));

        return in_array($clean, ['7d', '30d', '45d', '90d', 'custom'], true) ? $clean : '';
    }

    private function normalizeDateInput(string $value): string
    {
        $clean = trim($value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
            return '';
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $clean)->format('Y-m-d');
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @param  array<string, string>  $filters
     */
    public function filteredQuery(array $filters): Builder
    {
        $query = BapNumber::query()->with([
            'creator:id,name',
            'revisionNotes.coordinator:id,name',
            'revisionNotes.creator:id,name',
            'bap:id,audit_id,number,store_id,bap_date',
            'bap.audit:id,category_id,status,audit_number',
            'bap.audit.category:id,name',
            'bap.audit.latestClosureRequest.reviewer:id,name',
            'bap.audit.closureCoordinators:id,name',
            'bap.audit.documents' => fn ($q) => $q->where('document_type', 'LHP')
                ->select(['id', 'audit_id', 'document_type', 'title', 'file_path', 'file_name'])
                ->latest('id'),
            'auditDocument:id,audit_id,document_type,title,file_path,file_name',
            'auditDocument.audit:id,category_id,status,audit_number',
            'auditDocument.audit.category:id,name',
            'auditDocument.audit.latestClosureRequest.reviewer:id,name',
            'auditDocument.audit.closureCoordinators:id,name',
            'auditDocument.audit.documents' => fn ($q) => $q->where('document_type', 'LHP')
                ->select(['id', 'audit_id', 'document_type', 'title', 'file_path', 'file_name'])
                ->latest('id'),
            'checkedByUser:id,name',
            'nbhItems',
        ]);

        if ($filters['search'] !== '') {
            $rawSearch = $filters['search'];
            $term = '%' . $rawSearch . '%';
            $query->where(function (Builder $q) use ($term, $rawSearch) {
                $q->where('formatted_bap_number', 'like', $term)
                    ->orWhere('primary_business_entity', 'like', $term)
                    ->orWhere('bank_burden_entity', 'like', $term)
                    ->orWhere('salary_burden_entity', 'like', $term)
                    ->orWhere('business_entities', 'like', $term)
                    ->orWhere('pic', 'like', $term)
                    ->orWhere('store_code', 'like', $term)
                    ->orWhere('location_name', 'like', $term)
                    ->orWhere('purpose', 'like', $term)
                    ->orWhere('refnote', 'like', $term)
                    ->orWhere('receipt_proof', 'like', $term)
                    ->orWhere('hrd_pic', 'like', $term)
                    ->orWhere('period_label', 'like', $term)
                    ->orWhere('so_result_types', 'like', $term)
                    ->orWhere('attachment_name', 'like', $term)
                    ->orWhereHas('nbhItems', function (Builder $iq) use ($term) {
                        $iq->where('employee_name', 'like', $term)
                            ->orWhere('nik', 'like', $term)
                            ->orWhere('notes', 'like', $term);
                    });

                if (ctype_digit($rawSearch)) {
                    $q->orWhere('bap_number', (int) $rawSearch);
                }
            });
        }

        if (($filters['bap_number'] ?? '') !== '') {
            $rawNum = preg_replace('/\s+/', '', (string) $filters['bap_number']) ?? '';
            if (preg_match('/^(\d+)-(\d+)$/', $rawNum, $m)) {
                $min = min((int) $m[1], (int) $m[2]);
                $max = max((int) $m[1], (int) $m[2]);
                $query->whereBetween('bap_number', [$min, $max]);
            } elseif (preg_match('/^\d+$/', $rawNum)) {
                $query->where('bap_number', (int) $rawNum);
            }
        }

        if (($filters['audit_category_id'] ?? '') !== '' && is_numeric($filters['audit_category_id'])) {
            $categoryId = (int) $filters['audit_category_id'];
            $query->where(function (Builder $q) use ($categoryId) {
                $q->whereHas('auditDocument.audit', fn (Builder $aq) => $aq->where('category_id', $categoryId))
                    ->orWhereHas('bap.audit', fn (Builder $bq) => $bq->where('category_id', $categoryId))
                    ->orWhereIn('formatted_bap_number', Audit::where('category_id', $categoryId)->select('audit_number'));
            });
        }

        $selectedEntities = $this->parseEntityFilter($filters['business_entity'] ?? '');
        if (!empty($selectedEntities)) {
            $query->where(function (Builder $outer) use ($selectedEntities) {
                foreach ($selectedEntities as $entity) {
                    $outer->orWhere(function (Builder $q) use ($entity) {
                        $q->where('primary_business_entity', $entity)
                            ->orWhere('bank_burden_entity', $entity)
                            ->orWhereJsonContains('business_entities', $entity);
                    });
                }
            });
        }

        if (($filters['salary_entity'] ?? '') !== '') {
            $sal = $filters['salary_entity'];
            $query->where(function (Builder $q) use ($sal) {
                $q->where('salary_burden_entity', $sal)
                    ->orWhere(function (Builder $fallback) use ($sal) {
                        $fallback->whereNull('salary_burden_entity')
                            ->where(function (Builder $sub) use ($sal) {
                                $sub->where('bank_burden_entity', $sal)
                                    ->orWhere(function (Builder $sub2) use ($sal) {
                                        $sub2->whereNull('bank_burden_entity')
                                            ->where('primary_business_entity', $sal);
                                    });
                            });
                    })
                    ->orWhereHas('nbhItems', fn (Builder $iq) => $iq->where('salary_burden_entity', $sal));
            });
        }

        if (($filters['period_label'] ?? '') !== '') {
            $query->where('period_label', strtoupper($filters['period_label']));
        }

        [$dateFrom, $dateTo] = $this->resolveDateBounds($filters);
        if ($dateFrom !== null) {
            $query->whereDate('bap_date', '>=', $dateFrom);
        }
        if ($dateTo !== null) {
            $query->whereDate('bap_date', '<=', $dateTo);
        }

        if ($filters['status'] !== '' && in_array($filters['status'], [BapNumber::STATUS_PENDING, BapNumber::STATUS_SELESAI], true)) {
            $query->where('status', $filters['status']);
        }

        if ($filters['so_result_type'] !== '') {
            $query->whereJsonContains('so_result_types', $filters['so_result_type']);
        }

        $dir = $filters['sort_dir'] === 'desc' ? 'desc' : 'asc';

        match ($filters['sort_by']) {
            'business_entity' => $query->orderBy('primary_business_entity', $dir)->orderBy('bap_number', 'asc')->orderBy('bap_date', 'asc'),
            'bap_number'      => $query->orderBy('bap_number', $dir)->orderBy('primary_business_entity', 'asc'),
            'nominal'         => $query->orderBy('nominal', $dir)->orderBy('primary_business_entity', 'asc'),
            default           => $query->orderBy('bap_date', $dir)->orderBy('id', $dir),
        };

        return $query;
    }

    /**
     * @param  Collection<int, BapNumber>  $records
     * @return array<int, array<string, mixed>>
     */
    public function buildSalaryRecap(Collection $records): array
    {
        $groups = [];

        foreach ($records as $record) {
            $defaultSalaryEntity = $record->resolvedSalaryEntity();
            $defaultHrd = trim((string) ($record->hrd_pic ?? ''));

            if ($record->nbhItems->isEmpty()) {
                if (!isset($groups[$defaultSalaryEntity])) {
                    $groups[$defaultSalaryEntity] = [
                        'salary_entity' => $defaultSalaryEntity,
                        'total_amount'  => 0.0,
                        'bap_ids'       => [],
                        'employee_rows' => 0,
                        'hrd_pics'      => [],
                    ];
                }
                $groups[$defaultSalaryEntity]['bap_ids'][$record->id] = true;
                if ($defaultHrd !== '') {
                    $groups[$defaultSalaryEntity]['hrd_pics'][$defaultHrd] = true;
                }
                continue;
            }

            foreach ($record->nbhItems as $item) {
                $salaryEntity = trim((string) ($item->salary_burden_entity ?: $defaultSalaryEntity)) ?: 'LAINNYA';
                $hrdPic = trim((string) ($item->hrd_pic ?: $defaultHrd));

                if (!isset($groups[$salaryEntity])) {
                    $groups[$salaryEntity] = [
                        'salary_entity' => $salaryEntity,
                        'total_amount'  => 0.0,
                        'bap_ids'       => [],
                        'employee_rows' => 0,
                        'hrd_pics'      => [],
                    ];
                }

                $groups[$salaryEntity]['total_amount'] += (float) $item->amount;
                $groups[$salaryEntity]['bap_ids'][$record->id] = true;
                $groups[$salaryEntity]['employee_rows']++;
                if ($hrdPic !== '') {
                    $groups[$salaryEntity]['hrd_pics'][$hrdPic] = true;
                }
            }
        }

        return collect($groups)
            ->map(fn (array $g) => [
                'salary_entity' => $g['salary_entity'],
                'total_amount'  => round((float) $g['total_amount'], 2),
                'bap_count'     => count($g['bap_ids']),
                'employee_rows' => $g['employee_rows'],
                'hrd_pics'      => array_keys($g['hrd_pics']),
            ])
            ->sortByDesc('total_amount')
            ->values()
            ->all();
    }

    /**
     * Build per-business-entity NBH, Pembagian Tim, NBL, and Write Off / Koreksi summary
     * for the active filtered dataset (shown cleanly when a date range or period filter is active).
     *
     * @param  Collection<int, BapNumber>  $records
     * @return array<int, array<string, mixed>>
     */
    public function buildEntityPeriodBreakdown(Collection $records): array
    {
        $groups = [];

        foreach ($records as $record) {
            $entity = $record->resolvedBankEntity();

            if (!isset($groups[$entity])) {
                $groups[$entity] = [
                    'entity'           => $entity,
                    'bap_count'        => 0,
                    'nbh_exam'         => 0.0,
                    'nbh_additional'   => 0.0,
                    'nbh_total'        => 0.0,
                    'allocation_total' => 0.0,
                    'nbl_total'        => 0.0,
                    'write_off_amount' => 0.0,
                    'write_off_count'  => 0,
                    'write_off_notes'  => [],
                ];
            }

            $exam = (float) ($record->nominal ?? 0);
            $additional = (float) ($record->nbh_additional_amount ?? 0);
            $nbl = (float) ($record->nbl_amount ?? 0);
            $alloc = (float) $record->nbhItems->sum(fn ($item) => (float) $item->amount);

            $soTypes = is_array($record->so_result_types) ? $record->so_result_types : [];
            $woNote = trim((string) ($record->write_off_note ?? ''));
            $hasWoType = in_array('WRITE OFF', $soTypes, true) || in_array('KOREKSI', $soTypes, true);
            $hasWoNote = $woNote !== '' && $woNote !== '-';
            $woAmount = $hasWoNote ? $this->parseWriteOffAmount($woNote) : 0.0;

            $groups[$entity]['bap_count']++;
            $groups[$entity]['nbh_exam'] += $exam;
            $groups[$entity]['nbh_additional'] += $additional;
            $groups[$entity]['nbh_total'] += ($exam + $additional);
            $groups[$entity]['allocation_total'] += $alloc;
            $groups[$entity]['nbl_total'] += $nbl;

            if ($hasWoType || $hasWoNote) {
                $groups[$entity]['write_off_count']++;
                $groups[$entity]['write_off_amount'] += $woAmount;
                if ($hasWoNote && count($groups[$entity]['write_off_notes']) < 3 && !in_array($woNote, $groups[$entity]['write_off_notes'], true)) {
                    $groups[$entity]['write_off_notes'][] = $woNote;
                }
            }
        }

        return collect($groups)
            ->map(fn (array $g) => [
                'entity'           => $g['entity'],
                'bap_count'        => $g['bap_count'],
                'nbh_exam'         => round($g['nbh_exam'], 2),
                'nbh_additional'   => round($g['nbh_additional'], 2),
                'nbh_total'        => round($g['nbh_total'], 2),
                'allocation_total' => round($g['allocation_total'], 2),
                'nbl_total'        => round($g['nbl_total'], 2),
                'write_off_amount' => round($g['write_off_amount'], 2),
                'write_off_count'  => $g['write_off_count'],
                'write_off_notes'  => $g['write_off_notes'],
            ])
            ->sort(function (array $a, array $b) {
                $weightA = $a['nbh_total'] + $a['allocation_total'] + $a['nbl_total'] + $a['write_off_amount'];
                $weightB = $b['nbh_total'] + $b['allocation_total'] + $b['nbl_total'] + $b['write_off_amount'];
                if ($weightA !== $weightB) {
                    return $weightB <=> $weightA;
                }
                if ($a['bap_count'] !== $b['bap_count']) {
                    return $b['bap_count'] <=> $a['bap_count'];
                }
                return strcmp($a['entity'], $b['entity']);
            })
            ->values()
            ->all();
    }

    /**
     * Extract numeric Rupiah value from write_off_note only when formatted as a currency/number
     * (e.g. "Rp 150.000", "150.000", "150000", "150.000,50") so text notes like "2 pcs" are not miscounted.
     */
    private function parseWriteOffAmount(string $note): float
    {
        $clean = trim($note);
        if ($clean === '') {
            return 0.0;
        }

        $candidate = null;
        if (preg_match('/^(?:rp\.?\s*)?([\d.,]+)(?:\s*,-)?$/i', $clean, $m)) {
            $candidate = $m[1];
        } elseif (preg_match('/rp\.?\s*([\d.,]+)/i', $clean, $m)) {
            $candidate = $m[1];
        }

        if ($candidate === null) {
            return 0.0;
        }

        // Indonesian format "150.000,50" vs "150.000" vs standard decimal "150000.50"
        if (str_contains($candidate, '.') && str_contains($candidate, ',')) {
            if (strrpos($candidate, ',') > strrpos($candidate, '.')) {
                $normalized = str_replace('.', '', $candidate);
                $normalized = str_replace(',', '.', $normalized);
            } else {
                $normalized = str_replace(',', '', $candidate);
            }
        } elseif (str_contains($candidate, '.')) {
            $normalized = preg_match('/^\d{1,3}(\.\d{3})+$/', $candidate)
                ? str_replace('.', '', $candidate)
                : $candidate;
        } elseif (str_contains($candidate, ',')) {
            $normalized = preg_match('/^\d{1,3}(,\d{3})+$/', $candidate)
                ? str_replace(',', '', $candidate)
                : str_replace(',', '.', $candidate);
        } else {
            $normalized = $candidate;
        }

        return is_numeric($normalized) ? max(0.0, (float) $normalized) : 0.0;
    }

    /**
     * @param  Collection<string, Audit>|null  $auditsByNumber
     * @param  array{status: string, label: string, names: array<int, string>, reviewed_by: ?string, reviewed_at: ?string}|null  $coordinatorMeta
     * @return array<string, mixed>
     */
    public function serializeItem(BapNumber $item, ?Collection $auditsByNumber = null, ?array $coordinatorMeta = null): array
    {
        $itemsTotal = (float) $item->nbhItems->sum(fn ($r) => (float) $r->amount);
        $linkedAudit = $item->auditDocument?->audit
            ?? $item->bap?->audit
            ?? ($auditsByNumber && filled($item->formatted_bap_number) ? $auditsByNumber->get($item->formatted_bap_number) : null);
        $category = $linkedAudit?->category;
        $coordMeta = $coordinatorMeta ?? $this->resolveCoordinatorMeta($item, $auditsByNumber);
        $attachmentUrl = $item->effectiveAttachmentUrl();
        $attachmentLabel = $item->effectiveAttachmentLabel();

        $previewVersion = $item->updated_at?->timestamp ?? time();
        $previewUrl = null;
        $previewStreamUrl = null;
        $previewType = null;
        $previewAvailable = false;

        if ($item->bap_id && !$item->attachment_path) {
            $previewUrl = route('bap.export-pdf', ['bap' => $item->bap_id, 'inline' => 1, 'v' => $previewVersion]);
            $previewStreamUrl = $previewUrl;
            $previewType = 'pdf';
            $previewAvailable = true;
        } else {
            $rawPath = (string) ($item->attachment_path ?: $item->auditDocument?->file_path ?: '');
            if ($rawPath !== '') {
                $ext = strtolower(pathinfo(parse_url($rawPath, PHP_URL_PATH) ?: $rawPath, PATHINFO_EXTENSION));
                $previewType = $ext === 'pdf'
                    ? 'pdf'
                    : (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? 'image' : 'other');

                if (str_starts_with($rawPath, 'http://') || str_starts_with($rawPath, 'https://')) {
                    $previewUrl = $rawPath;
                    $previewStreamUrl = $rawPath;
                    $previewAvailable = true;
                } elseif (config('filesystems.default', 'local') === 's3') {
                    $previewUrl = route('bap-numbers.preview', ['bapNumber' => $item->id, 'v' => $previewVersion]);
                    $previewStreamUrl = route('bap-numbers.preview', ['bapNumber' => $item->id, 'stream' => 1, 'v' => $previewVersion]);
                    $previewAvailable = true;
                } else {
                    $existsLocally = false;
                    foreach (['public', 'local'] as $disk) {
                        try {
                            if (Storage::disk($disk)->exists($rawPath)) {
                                $existsLocally = true;
                                break;
                            }
                        } catch (\Throwable) {
                        }
                    }
                    $previewAvailable = $existsLocally;
                    $previewUrl = $existsLocally
                        ? route('bap-numbers.preview', ['bapNumber' => $item->id, 'v' => $previewVersion])
                        : $attachmentUrl;
                    $previewStreamUrl = $existsLocally
                        ? route('bap-numbers.preview', ['bapNumber' => $item->id, 'stream' => 1, 'v' => $previewVersion])
                        : null;
                }
            }
        }

        $lhpDoc = $linkedAudit?->documents?->firstWhere('document_type', 'LHP');
        $lhpName = $lhpDoc ? ($lhpDoc->file_name ?: $lhpDoc->title ?: 'LHP.pdf') : null;
        $lhpUrl = null;
        $lhpPreviewUrl = null;
        $lhpPreviewType = null;
        $lhpPreviewAvailable = false;

        if ($lhpDoc && filled($lhpDoc->file_path)) {
            $lhpRawPath = (string) $lhpDoc->file_path;
            $lhpExt = strtolower(pathinfo(parse_url($lhpRawPath, PHP_URL_PATH) ?: $lhpRawPath, PATHINFO_EXTENSION));
            $lhpPreviewType = $lhpExt === 'pdf'
                ? 'pdf'
                : (in_array($lhpExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? 'image' : 'other');

            $lhpRouteUrl = route('bap-numbers.preview', ['bapNumber' => $item->id, 'doc' => 'lhp']);
            if (str_starts_with($lhpRawPath, 'http://') || str_starts_with($lhpRawPath, 'https://')) {
                $lhpUrl = $lhpRawPath;
                $lhpPreviewUrl = $lhpRawPath;
                $lhpPreviewAvailable = true;
            } elseif (config('filesystems.default', 'local') === 's3') {
                $lhpUrl = $lhpRouteUrl;
                $lhpPreviewUrl = $lhpRouteUrl;
                $lhpPreviewAvailable = true;
            } else {
                $lhpExistsLocally = false;
                foreach (['public', 'local'] as $disk) {
                    try {
                        if (Storage::disk($disk)->exists($lhpRawPath)) {
                            $lhpExistsLocally = true;
                            break;
                        }
                    } catch (\Throwable) {
                    }
                }
                $lhpPreviewAvailable = $lhpExistsLocally;
                $lhpUrl = $lhpExistsLocally ? $lhpRouteUrl : $lhpDoc->file_url;
                $lhpPreviewUrl = $lhpUrl;
            }
        } elseif ($linkedAudit) {
            // Audit Finance & other audits without an uploaded LHP file still get live LHP PDF compiled from My Audit
            $lhpRouteUrl = route('bap-numbers.preview', ['bapNumber' => $item->id, 'doc' => 'lhp']);
            $lhpName = 'LHP ' . ($linkedAudit->audit_number ?: $item->formatted_bap_number) . '.pdf';
            $lhpUrl = $lhpRouteUrl;
            $lhpPreviewUrl = $lhpRouteUrl;
            $lhpPreviewType = 'pdf';
            $lhpPreviewAvailable = true;
        }

        return [
            'id'                      => $item->id,
            'bap_id'                  => $item->bap_id,
            'audit_document_id'       => $item->audit_document_id,
            'audit_category_id'       => $category ? (string) $category->id : '',
            'audit_category_name'     => $category?->name ?? '',
            'source_type'             => $item->bap_id ? 'BAP' : ($item->audit_document_id ? 'UPLOAD' : 'MANUAL'),
            'bap_date'                => $item->bap_date?->format('Y-m-d'),
            'bap_date_display'        => $item->bap_date?->format('d/m/Y'),
            'business_entities'       => is_array($item->business_entities) ? $item->business_entities : [],
            'primary_business_entity' => $item->primary_business_entity,
            'bank_burden_entity'      => $item->resolvedBankEntity(),
            'salary_burden_entity'    => $item->resolvedSalaryEntity(),
            'bap_number'              => (int) $item->bap_number,
            'formatted_bap_number'    => $item->formatted_bap_number,
            'pic'                     => $item->pic,
            'store_code'              => $item->store_code,
            'location_name'           => $item->location_name,
            'location_display'        => $item->resolvedLocationLabel(),
            'purpose'                 => $item->purpose,
            'refnote'                 => $item->refnote,
            'receipt_proof'           => $item->receipt_proof,
            'write_off_note'          => $item->write_off_note,
            'so_result_types'         => is_array($item->so_result_types) ? $item->so_result_types : [],
            'nominal'                 => (float) ($item->nominal ?? 0),
            'nbl_amount'              => (float) ($item->nbl_amount ?? 0),
            'nbh_additional_amount'   => (float) ($item->nbh_additional_amount ?? 0),
            'nbh_items_total'         => round($itemsTotal, 2),
            'status'                   => $item->status,
            'status_label'             => $item->statusLabel(),
            'coordinator_status'       => $coordMeta['status'],
            'coordinator_status_label' => $coordMeta['label'],
            'coordinator_names'        => $coordMeta['names'],
            'coordinator_reviewed_by'  => $coordMeta['reviewed_by'],
            'coordinator_reviewed_at'  => $coordMeta['reviewed_at'],
            'is_checked'               => (bool) $item->is_checked,
            'checked_at_label'        => $item->checked_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'checked_by_name'         => $item->checkedByUser?->name,
            'instruction'             => $item->instruction,
            'hrd_pic'                 => $item->hrd_pic,
            'period_label'            => $item->period_label ?: BapNumber::indonesianMonthUpper($item->bap_date),
            'attachment_name'         => $attachmentLabel,
            'attachment_url'          => $attachmentUrl,
            'lhp_name'                => $lhpName,
            'lhp_url'                 => $lhpUrl,
            'lhp_preview_url'         => $lhpPreviewUrl,
            'lhp_preview_type'        => $lhpPreviewType,
            'lhp_preview_available'   => $lhpPreviewAvailable,
            'bap_pdf_url'             => $item->effectivePdfUrl(),
            'preview_url'             => $previewUrl,
            'preview_stream_url'      => $previewStreamUrl,
            'preview_type'            => $previewType,
            'preview_available'       => $previewAvailable,
            'bap_show_url'            => $item->bap_id ? route('bap.show', $item->bap_id) : null,
            'bap_edit_url'            => $item->bap_id ? route('bap.edit', $item->bap_id) : null,
            'has_manual_attachment'   => filled($item->attachment_path),
            'creator_name'            => $item->creator?->name,
            'open_revision_count'     => $item->relationLoaded('revisionNotes')
                ? $item->revisionNotes->whereNull('resolved_at')->count()
                : 0,
            'revision_notes'          => $item->relationLoaded('revisionNotes')
                ? $item->revisionNotes->map(fn ($rn) => [
                    'id'               => $rn->id,
                    'coordinator_id'   => $rn->coordinator_id,
                    'coordinator_name' => $rn->coordinator?->name,
                    'note'             => $rn->note,
                    'attachment_name'  => $rn->attachment_name,
                    'attachment_url'   => filled($rn->attachment_path) ? route('bap-numbers.revision-notes.attachment', $rn->id) : null,
                    'is_image'         => $rn->isImageAttachment(),
                    'wa_sent'          => (bool) $rn->wa_sent,
                    'is_resolved'      => $rn->resolved_at !== null,
                    'resolved_at'      => $rn->resolved_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
                    'created_by_name'  => $rn->creator?->name ?? 'Admin',
                    'created_at_label' => $rn->created_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
                ])->values()->all()
                : [],
            'nbh_items'               => $item->nbhItems->map(fn ($row) => [
                'id'                   => $row->id,
                'nik'                  => $row->nik ?? '',
                'employee_name'        => $row->employee_name,
                'position'             => $row->position ?? '',
                'percentage'           => $row->percentage !== null ? (float) $row->percentage : '',
                'amount'               => (float) $row->amount,
                'salary_burden_entity' => $row->salary_burden_entity ?? '',
                'hrd_pic'              => $row->hrd_pic ?? '',
                'notes'                => $row->notes ?? '',
            ])->values()->all(),
        ];
    }
}
