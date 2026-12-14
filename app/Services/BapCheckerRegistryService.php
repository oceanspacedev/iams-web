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
        $records = $this->filteredQuery($filters)->get();

        $totalAllocation = (float) $records->sum(
            fn (BapNumber $r) => $r->nbhItems->sum(fn ($item) => (float) $item->amount)
        );

        $summary = [
            'total'                => $records->count(),
            'pending'              => $records->where('status', BapNumber::STATUS_PENDING)->count(),
            'selesai'              => $records->where('status', BapNumber::STATUS_SELESAI)->count(),
            'checked_count'        => $records->where('is_checked', true)->count(),
            'synced_count'         => $records->filter(fn ($r) => $r->bap_id || $r->audit_document_id)->count(),
            'total_nominal'        => (float) $records->sum(fn ($r) => (float) ($r->nominal ?? 0)),
            'total_nbh_allocation' => $totalAllocation,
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
                    ->orWhereHas('bap.audit', fn (Builder $bq) => $bq->where('category_id', $categoryId));
            });
        }
        if ($filters['business_entity'] !== '') {
            $entity = $filters['business_entity'];
            $bapNumberOptionsQuery->where(function (Builder $q) use ($entity) {
                $q->where('primary_business_entity', $entity)
                    ->orWhere('bank_burden_entity', $entity)
                    ->orWhereJsonContains('business_entities', $entity);
            });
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

        $unlinkedNumbers = $records
            ->filter(fn (BapNumber $r) => !$r->auditDocument?->audit && !$r->bap?->audit && filled($r->formatted_bap_number))
            ->pluck('formatted_bap_number')
            ->unique()
            ->values();

        $auditsByNumber = $unlinkedNumbers->isNotEmpty()
            ? Audit::query()
                ->with(['category:id,name', 'documents' => fn ($q) => $q->where('document_type', 'LHP')
                    ->select(['id', 'audit_id', 'document_type', 'title', 'file_path', 'file_name'])
                    ->latest('id')])
                ->whereIn('audit_number', $unlinkedNumbers->all())
                ->get()
                ->keyBy('audit_number')
            : collect();

        return [
            'filters' => $filters,
            'records' => $records,
            'payload' => [
                'items'            => $records->map(fn (BapNumber $item) => $this->serializeItem($item, $auditsByNumber))->values(),
                'salaryRecap'      => $this->buildSalaryRecap($records),
                'summary'          => $summary,
                'filters'          => $filters,
                'unsyncedBapCount' => 0,
                'options'          => [
                    'auditCategories'   => $auditCategories,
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

        // Pull latest NBH/NBL totals from My Audit findings for unchecked single-BAP records still at 0
        BapNumber::query()
            ->where('is_checked', false)
            ->where('status', '!=', BapNumber::STATUS_SELESAI)
            ->where(function (Builder $q) {
                $q->where('nominal', '<=', 0)
                    ->orWhereNull('nominal')
                    ->orWhere('nbl_amount', '<=', 0)
                    ->orWhereNull('nbl_amount');
            })
            ->where(function (Builder $q) {
                $q->whereNotNull('audit_document_id')
                    ->orWhereNotNull('bap_id');
            })
            ->with([
                'auditDocument.audit.findings:id,audit_id,loss_amount,surplus_amount,severity',
                'auditDocument.audit.documents:id,audit_id,document_type',
                'bap.audit.findings:id,audit_id,loss_amount,surplus_amount,severity',
                'bap.audit.documents:id,audit_id,document_type',
            ])
            ->each(function (BapNumber $record) {
                $audit = $record->auditDocument?->audit ?: $record->bap?->audit;
                if (!$audit || $audit->findings->isEmpty()) {
                    return;
                }

                $bapDocsCount = $audit->documents->where('document_type', 'BAP')->count();
                if ($bapDocsCount > 1) {
                    return;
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
            });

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
        return [
            'search'            => trim((string) $request->input('search', '')),
            'bap_number'        => trim((string) $request->input('bap_number', '')),
            'audit_category_id' => trim((string) $request->input('audit_category_id', '')),
            'business_entity'   => trim((string) $request->input('business_entity', '')),
            'salary_entity'   => trim((string) $request->input('salary_entity', '')),
            'period_label'    => trim((string) $request->input('period_label', '')),
            'status'          => trim((string) $request->input('status', '')),
            'so_result_type'  => trim((string) $request->input('so_result_type', '')),
            'sort_by'         => (string) $request->input('sort_by', 'bap_date'),
            'sort_dir'        => strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc',
        ];
    }

    /**
     * @param  array<string, string>  $filters
     */
    public function filteredQuery(array $filters): Builder
    {
        $query = BapNumber::query()->with([
            'creator:id,name',
            'bap:id,audit_id,number,store_id,bap_date',
            'bap.audit:id,category_id',
            'bap.audit.category:id,name',
            'bap.audit.documents' => fn ($q) => $q->where('document_type', 'LHP')
                ->select(['id', 'audit_id', 'document_type', 'title', 'file_path', 'file_name'])
                ->latest('id'),
            'auditDocument:id,audit_id,document_type,title,file_path,file_name',
            'auditDocument.audit:id,category_id',
            'auditDocument.audit.category:id,name',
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
                    ->orWhereHas('bap.audit', fn (Builder $bq) => $bq->where('category_id', $categoryId));
            });
        }

        if ($filters['business_entity'] !== '') {
            $entity = $filters['business_entity'];
            $query->where(function (Builder $q) use ($entity) {
                $q->where('primary_business_entity', $entity)
                    ->orWhere('bank_burden_entity', $entity)
                    ->orWhereJsonContains('business_entities', $entity);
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
     * @param  Collection<string, Audit>|null  $auditsByNumber
     * @return array<string, mixed>
     */
    public function serializeItem(BapNumber $item, ?Collection $auditsByNumber = null): array
    {
        $itemsTotal = (float) $item->nbhItems->sum(fn ($r) => (float) $r->amount);
        $linkedAudit = $item->auditDocument?->audit
            ?? $item->bap?->audit
            ?? ($auditsByNumber && filled($item->formatted_bap_number) ? $auditsByNumber->get($item->formatted_bap_number) : null);
        $category = $linkedAudit?->category;
        $attachmentUrl = $item->effectiveAttachmentUrl();
        $attachmentLabel = $item->effectiveAttachmentLabel();

        $previewUrl = null;
        $previewType = null;
        $previewAvailable = false;

        if ($item->bap_id && !$item->attachment_path) {
            $previewUrl = route('bap.export-pdf', ['bap' => $item->bap_id, 'inline' => 1]);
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
                    $previewAvailable = true;
                } elseif (config('filesystems.default', 'local') === 's3') {
                    $previewUrl = route('bap-numbers.preview', $item->id);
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
                    $previewUrl = $existsLocally ? route('bap-numbers.preview', $item->id) : $attachmentUrl;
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
            'status'                  => $item->status,
            'status_label'            => $item->statusLabel(),
            'is_checked'              => (bool) $item->is_checked,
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
            'preview_type'            => $previewType,
            'preview_available'       => $previewAvailable,
            'bap_show_url'            => $item->bap_id ? route('bap.show', $item->bap_id) : null,
            'bap_edit_url'            => $item->bap_id ? route('bap.edit', $item->bap_id) : null,
            'has_manual_attachment'   => filled($item->attachment_path),
            'creator_name'            => $item->creator?->name,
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
