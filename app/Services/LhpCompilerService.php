<?php

namespace App\Services;

use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\BusinessEntity;
use App\Models\Finding;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class LhpCompilerService
{
    private const ALLOWED_STATUSES = [
        Finding::STATUS_OPEN,
        Finding::STATUS_IN_PROGRESS,
        Finding::STATUS_WAITING_VERIFICATION,
        Finding::STATUS_VERIFIED,
        Finding::STATUS_CLOSED,
        'UNCLOSED',
    ];

    /**
     * Parse and normalize filter parameters from HTTP request.
     *
     * @return array{mode: string, audit_id: ?int, store_id: ?int, start_date: ?string, end_date: ?string, category_id: ?int, status: ?string, should_compile: bool}
     */
    public function parseFilters(Request $request): array
    {
        $auditId = $this->positiveInt($request->query('audit_id'));
        $storeId = $this->positiveInt($request->query('store_id'));
        $categoryId = $this->positiveInt($request->query('category_id'));

        $mode = (string) $request->query('mode', '');
        if (!in_array($mode, ['store_period', 'audit'], true)) {
            $mode = $auditId ? 'audit' : 'store_period';
        }

        $startDate = $this->validDate($request->query('start_date'));
        $endDate = $this->validDate($request->query('end_date'));
        if ($startDate && $endDate && $startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $statusRaw = strtoupper(trim((string) $request->query('status', '')));
        $status = in_array($statusRaw, self::ALLOWED_STATUSES, true) ? $statusRaw : null;

        $shouldCompile = $request->boolean('compile')
            || ($mode === 'audit' && $auditId !== null)
            || ($mode === 'store_period' && $storeId !== null);

        return [
            'mode'               => $mode,
            'audit_id'           => $auditId,
            'store_id'           => $storeId,
            'start_date'         => $startDate,
            'end_date'           => $endDate,
            'category_id'        => $categoryId,
            'status'             => $status,
            'business_entity_id' => $this->positiveInt($request->query('business_entity_id')),
            'should_compile'     => $shouldCompile,
        ];
    }

    /**
     * Build dropdown options and quick-access audit list scoped to the current user.
     */
    public function pageOptions(User $user): array
    {
        $audits = $this->scopedAuditQuery($user)
            ->with(['store', 'category', 'auditor', 'auditors'])
            ->withCount([
                'findings',
                'findings as closed_findings_count' => fn ($q) => $q->where('status', Finding::STATUS_CLOSED),
            ])
            ->orderByDesc('audit_date')
            ->orderByDesc('id')
            ->get();

        $stores = $audits
            ->filter(fn (Audit $a) => $a->store !== null)
            ->groupBy('store_id')
            ->map(function (Collection $storeAudits) {
                $store = $storeAudits->first()->store;
                $dates = $storeAudits
                    ->pluck('audit_date')
                    ->filter()
                    ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                return [
                    'id'                => $store->id,
                    'code'              => $store->code,
                    'name'              => $store->name,
                    'business_entity'   => $store->business_entity,
                    'type'              => $store->type,
                    'area'              => $store->area,
                    'regional'          => $store->regional,
                    'audits_count'      => $storeAudits->count(),
                    'findings_count'    => (int) $storeAudits->sum('findings_count'),
                    'audit_dates'       => $dates,
                    'latest_audit_date' => !empty($dates) ? end($dates) : null,
                ];
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        $auditList = $audits->map(function (Audit $audit) {
            $total = (int) $audit->findings_count;
            $closed = (int) $audit->closed_findings_count;

            return [
                'id'              => $audit->id,
                'audit_number'    => $audit->audit_number,
                'title'           => $audit->title,
                'store_id'        => $audit->store_id,
                'store_name'      => $audit->store?->name ?? '—',
                'store_code'      => $audit->store?->code ?? '—',
                'business_entity' => $audit->store?->business_entity,
                'category_id'     => $audit->category_id,
                'category_name'   => $audit->category?->name ?? '—',
                'audit_type'      => $audit->audit_type,
                'audit_date'      => $audit->audit_date ? Carbon::parse($audit->audit_date)->format('Y-m-d') : null,
                'audit_date_label'=> $audit->audit_date ? Carbon::parse($audit->audit_date)->format('d M Y') : '—',
                'status'          => $audit->status,
                'auditor_name'    => $this->teamNames($audit),
                'findings_count'  => $total,
                'closed_count'    => $closed,
                'open_count'      => max(0, $total - $closed),
            ];
        })->values();

        $entities = BusinessEntity::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (BusinessEntity $e) => $e->toLetterheadArray())
            ->values()
            ->all();

        return [
            'stores'        => $stores,
            'audits'        => $auditList->all(),
            'recentAudits'  => $auditList->take(6)->all(),
            'categories'    => AuditCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'entities'      => $entities,
        ];
    }

    /**
     * Compile structured LHP report data from database records.
     */
    public function compile(User $user, array $filters): ?array
    {
        if (empty($filters['should_compile'])) {
            return null;
        }

        $auditQuery = !empty($filters['unscoped'])
            ? Audit::query()->with(['store', 'category', 'auditor', 'auditors', 'documents.uploader'])
            : $this->scopedAuditQuery($user)
                ->with(['store', 'category', 'auditor', 'auditors', 'documents.uploader']);

        if ($filters['mode'] === 'audit') {
            if (!$filters['audit_id']) {
                return null;
            }
            $auditQuery->where('id', $filters['audit_id']);
        } else {
            if (!$filters['store_id']) {
                return null;
            }
            $auditQuery->where('store_id', $filters['store_id']);
            if ($filters['category_id']) {
                $auditQuery->where('category_id', $filters['category_id']);
            }
            if ($filters['start_date']) {
                $auditQuery->whereDate('audit_date', '>=', $filters['start_date']);
            }
            if ($filters['end_date']) {
                $auditQuery->whereDate('audit_date', '<=', $filters['end_date']);
            }
        }

        $audits = $auditQuery
            ->orderBy('audit_date')
            ->orderBy('id')
            ->get();

        if ($audits->isEmpty()) {
            return [
                'empty'  => true,
                'reason' => 'Tidak ada audit yang cocok dengan toko/periode atau nomor surat tugas yang dipilih.',
            ];
        }

        $auditIds = $audits->pluck('id')->all();

        $findingQuery = Finding::query()
            ->whereIn('audit_id', $auditIds)
            ->with([
                'audit.store',
                'audit.category',
                'audit.auditor',
                'audit.auditors',
                'category',
                'sop',
                'actionPlan',
                'severityReviewer',
            ])
            ->withCount('evidences');

        if ($filters['category_id']) {
            $findingQuery->where('category_id', $filters['category_id']);
        }

        if ($filters['status'] === 'UNCLOSED') {
            $findingQuery->where('status', '!=', Finding::STATUS_CLOSED);
        } elseif ($filters['status']) {
            $findingQuery->where('status', $filters['status']);
        }

        $findings = $findingQuery
            ->get()
            ->unique('id')
            ->sortBy(fn (Finding $f) => sprintf(
                '%s|%010d|%010d',
                $f->audit?->audit_date ? Carbon::parse($f->audit->audit_date)->format('Y-m-d') : '9999-12-31',
                $f->audit_id,
                $f->id
            ))
            ->values();

        $store = $audits->first()->store;
        $firstDate = $audits->pluck('audit_date')->filter()->min();
        $lastDate = $audits->pluck('audit_date')->filter()->max();

        $periodStart = $filters['start_date']
            ? Carbon::parse($filters['start_date'])->format('d M Y')
            : ($firstDate ? Carbon::parse($firstDate)->format('d M Y') : '—');
        $periodEnd = $filters['end_date']
            ? Carbon::parse($filters['end_date'])->format('d M Y')
            : ($lastDate ? Carbon::parse($lastDate)->format('d M Y') : '—');
        $periodLabel = $periodStart === $periodEnd ? $periodStart : "{$periodStart} s.d. {$periodEnd}";

        $auditorsLabel = $audits
            ->flatMap(fn (Audit $a) => collect([$a->auditor?->name])->merge($a->auditors?->pluck('name') ?? []))
            ->filter()
            ->unique()
            ->values()
            ->implode(', ') ?: '—';

        $categoriesLabel = $audits
            ->map(fn (Audit $a) => $a->category?->name)
            ->filter()
            ->unique()
            ->values()
            ->implode(', ') ?: '—';

        $auditTypesLabel = $audits
            ->pluck('audit_type')
            ->filter()
            ->unique()
            ->values()
            ->implode(', ') ?: '—';

        $coordinatorName = $findings
            ->map(fn (Finding $f) => $f->severityReviewer?->name)
            ->filter()
            ->first() ?? 'Koordinator Audit';

        $auditeePic = $findings
            ->map(fn (Finding $f) => $f->actionPlan?->pic)
            ->filter()
            ->countBy()
            ->sortDesc()
            ->keys()
            ->first() ?? 'Kepala Toko / Pimpinan Unit';

        $documentNumber = $this->buildDocumentNumber($audits, $store?->code, $filters);

        $matchedEntities = BusinessEntity::resolveForStore($store?->business_entity);
        $overrideEntityId = $this->positiveInt($filters['business_entity_id'] ?? null);
        $primaryEntity = $overrideEntityId
            ? (BusinessEntity::active()->find($overrideEntityId) ?? $matchedEntities->first())
            : $matchedEntities->first();

        $groups = $this->groupFindings($findings, $audits);
        $summary = $this->buildSummary($findings, $audits->count(), count($groups));

        $auditsIncluded = $audits->map(fn (Audit $a) => [
            'id'              => $a->id,
            'audit_number'    => $a->audit_number,
            'title'           => $a->title,
            'audit_date'      => $a->audit_date ? Carbon::parse($a->audit_date)->format('d M Y') : '—',
            'category_name'   => $a->category?->name ?? '—',
            'audit_type'      => $a->audit_type ?: '—',
            'status'          => $a->status,
            'auditors_label'  => $this->teamNames($a),
            'findings_count'  => $findings->where('audit_id', $a->id)->count(),
        ])->values()->all();

        $signedDocuments = $audits
            ->flatMap(function (Audit $audit) {
                return $audit->documents->map(fn ($doc) => [
                    'id'            => $doc->id,
                    'audit_number'  => $audit->audit_number,
                    'document_type' => $doc->document_type,
                    'title'         => $doc->title ?: $doc->file_name,
                    'file_name'     => $doc->file_name,
                    'file_url'      => $doc->file_url,
                    'uploader_name' => $doc->uploader?->name ?? '—',
                    'created_at'    => $doc->created_at?->format('d M Y') ?? '—',
                ]);
            })
            ->sortBy(fn ($d) => $d['document_type'] === 'LHP' ? 0 : ($d['document_type'] === 'BAP' ? 1 : 2))
            ->values()
            ->all();

        return [
            'empty' => false,
            'meta'  => [
                'mode'              => $filters['mode'],
                'document_number'   => $documentNumber,
                'title'             => 'LAPORAN HASIL PEMERIKSAAN (LHP)',
                'subtitle'          => $filters['mode'] === 'audit'
                    ? "SURAT TUGAS {$audits->first()->audit_number} | " . strtoupper((string) ($store?->name ?? '—'))
                    : 'REKAPITULASI TEMUAN PER RUANG LINGKUP | ' . strtoupper((string) ($store?->name ?? '—')) . ' | PERIODE: ' . strtoupper($periodLabel),
                'period_label'      => $periodLabel,
                'generated_at'      => now()->format('d M Y, H:i') . ' WIB',
                'store'             => [
                    'id'              => $store?->id,
                    'code'            => $store?->code ?? '—',
                    'name'            => $store?->name ?? '—',
                    'business_entity' => $store?->business_entity ?: '—',
                    'type'            => $store?->type ?: 'toko',
                    'area'            => $store?->area ?: '—',
                    'regional'        => $store?->regional ?: '—',
                    'address'         => $store?->address ?: '—',
                ],
                'categories_label'  => $categoriesLabel,
                'audit_types_label' => $auditTypesLabel,
                'auditors_label'    => $auditorsLabel,
                'coordinator_name'  => $coordinatorName,
                'auditee_pic'       => $auditeePic,
                'entity'            => $primaryEntity?->toLetterheadArray(),
                'matched_entities'  => $matchedEntities->map(fn (BusinessEntity $e) => $e->toLetterheadArray())->values()->all(),
            ],
            'summary'            => $summary,
            'groups'             => $groups,
            'audits_included'    => $auditsIncluded,
            'signed_documents'   => $signedDocuments,
            'default_conclusion' => $this->buildDefaultConclusion($store?->name ?? 'unit terkait', $summary, $periodLabel),
        ];
    }

    private function scopedAuditQuery(User $user): Builder
    {
        $query = Audit::query();

        if (!$user->hasAnyRole(['admin', 'chief', 'coordinator', 'asmen'])) {
            $query->forAuditor($user->id);
        }

        return $query;
    }

    private function groupFindings(Collection $findings, Collection $audits): array
    {
        $configuredTopics = $audits
            ->map(fn (Audit $a) => $a->category?->finding_topics)
            ->merge($findings->map(fn (Finding $f) => $f->category?->finding_topics))
            ->filter()
            ->flatten(1)
            ->values()
            ->all();

        $configuredOrder = array_flip($configuredTopics);

        $grouped = $findings
            ->groupBy(fn (Finding $f) => filled($f->finding_topic) ? trim($f->finding_topic) : ($f->category?->name ?? 'Lainnya'))
            ->sortBy(fn ($items, $topic) => $configuredOrder[$topic] ?? PHP_INT_MAX);

        $result = [];
        $groupIndex = 1;

        foreach ($grouped as $scopeName => $items) {
            $openCount = $items->where('status', '!=', Finding::STATUS_CLOSED)->count();
            $closedCount = $items->where('status', Finding::STATUS_CLOSED)->count();

            $formattedItems = $items->values()->map(function (Finding $f, int $idx) {
                $ap = $f->actionPlan;
                $isOverdue = $ap ? $ap->isOverdue() : false;

                return [
                    'no'                    => $idx + 1,
                    'id'                    => $f->id,
                    'audit_id'              => $f->audit_id,
                    'audit_number'          => $f->audit?->audit_number ?? '—',
                    'audit_date'            => $f->audit?->audit_date ? Carbon::parse($f->audit->audit_date)->format('Y-m-d') : null,
                    'audit_date_label'      => $f->audit?->audit_date ? Carbon::parse($f->audit->audit_date)->format('d M Y') : '—',
                    'category_name'         => $f->category?->name ?? $f->audit?->category?->name ?? '—',
                    'audit_type'            => $f->audit?->audit_type ?? '—',
                    'finding_topic'         => filled($f->finding_topic) ? $f->finding_topic : ($f->category?->name ?? 'Lainnya'),
                    'finding_text'          => $f->finding ?: '—',
                    'loss_amount'           => (float) ($f->loss_amount ?? 0),
                    'surplus_amount'        => (float) ($f->surplus_amount ?? 0),
                    'auditor_opinion'       => filled($f->auditor_opinion) ? $f->auditor_opinion : null,
                    'recommendation'        => filled($f->recommendation) ? $f->recommendation : null,
                    'sop_code'              => $f->sop?->code,
                    'sop_title'             => $f->sop?->title,
                    'severity'              => $f->severity ?: Finding::SEVERITY_MINOR,
                    'severity_label'        => $this->severityLabel($f->severity),
                    'severity_status'       => $f->severity_status,
                    'is_severity_locked'    => (bool) $f->is_severity_locked,
                    'action_plan'           => filled($ap?->action_plan) ? $ap->action_plan : null,
                    'pic'                   => filled($ap?->pic) ? $ap->pic : null,
                    'deadline_label'        => $ap?->formatted_deadline,
                    'action_plan_status'    => $ap?->status,
                    'is_overdue'            => $isOverdue,
                    'status'                => $f->status ?: Finding::STATUS_OPEN,
                    'status_label'          => $this->statusLabel($f->status),
                    'auditor_name'          => $f->audit ? $this->teamNames($f->audit) : '—',
                    'evidences_count'       => (int) ($f->evidences_count ?? 0),
                ];
            })->all();

            $result[] = [
                'index'            => $groupIndex++,
                'scope_name'       => $scopeName,
                'findings_count'   => $items->count(),
                'open_count'       => $openCount,
                'closed_count'     => $closedCount,
                'loss_subtotal'    => (float) $items->sum('loss_amount'),
                'surplus_subtotal' => (float) $items->sum('surplus_amount'),
                'items'            => $formattedItems,
            ];
        }

        return $result;
    }

    private function buildSummary(Collection $findings, int $auditsCount, int $scopesCount): array
    {
        $total = $findings->count();
        $open = $findings->where('status', Finding::STATUS_OPEN)->count();
        $inProgress = $findings->where('status', Finding::STATUS_IN_PROGRESS)->count();
        $waitingVerification = $findings->where('status', Finding::STATUS_WAITING_VERIFICATION)->count();
        $verified = $findings->where('status', Finding::STATUS_VERIFIED)->count();
        $closed = $findings->where('status', Finding::STATUS_CLOSED)->count();

        $overdue = $findings->filter(function (Finding $f) {
            return $f->status !== Finding::STATUS_CLOSED
                && $f->actionPlan
                && $f->actionPlan->isOverdue();
        })->count();

        $minor = $findings->filter(fn (Finding $f) => in_array($f->severity, [Finding::SEVERITY_MINOR, Finding::SEVERITY_OBSERVATION, null], true))->count();
        $medium = $findings->where('severity', Finding::SEVERITY_MEDIUM)->count();
        $major = $findings->filter(fn (Finding $f) => in_array($f->severity, [Finding::SEVERITY_MAJOR, Finding::SEVERITY_CRITICAL], true))->count();
        $continuous = $findings->where('severity', Finding::SEVERITY_CONTINUOUS)->count();
        $kesesuaian = $findings->where('severity', Finding::SEVERITY_KESESUAIAN)->count();

        return [
            'audits_count'    => $auditsCount,
            'scopes_count'    => $scopesCount,
            'total_findings'  => $total,
            'completion_rate' => $total > 0 ? round(($closed / $total) * 100, 1) : 100.0,
            'total_loss'      => (float) $findings->sum('loss_amount'),
            'total_surplus'   => (float) $findings->sum('surplus_amount'),
            'by_status'       => [
                'open'                 => $open,
                'in_progress'          => $inProgress,
                'waiting_verification' => $waitingVerification,
                'verified'             => $verified,
                'closed'               => $closed,
                'overdue'              => $overdue,
            ],
            'by_severity'     => [
                'minor'      => $minor,
                'medium'     => $medium,
                'major'      => $major,
                'continuous' => $continuous,
                'kesesuaian' => $kesesuaian,
            ],
        ];
    }

    private function buildDefaultConclusion(string $storeName, array $summary, string $periodLabel): string
    {
        $total = $summary['total_findings'];
        $closed = $summary['by_status']['closed'];
        $remaining = max(0, $total - $closed);
        $major = $summary['by_severity']['major'];
        $rate = $summary['completion_rate'];

        if ($total === 0) {
            return "Berdasarkan hasil pemeriksaan pada {$storeName} untuk periode {$periodLabel}, tidak terdapat catatan temuan yang tercatat sesuai filter yang dipilih.";
        }

        $text = "Berdasarkan hasil pemeriksaan audit pada {$storeName} periode {$periodLabel} mencakup {$summary['audits_count']} surat tugas, "
            . "tercatat {$total} temuan pada {$summary['scopes_count']} ruang lingkup. "
            . "Sebanyak {$closed} temuan ({$rate}%) telah berstatus Closed";

        if ($remaining > 0) {
            $text .= ", dan {$remaining} temuan masih dalam proses tindak lanjut / verifikasi sesuai target SLA masing-masing.";
        } else {
            $text .= " sehingga seluruh komitmen perbaikan telah diselesaikan.";
        }

        if ($major > 0) {
            $text .= " Perhatian prioritas diperlukan pada {$major} temuan kategori Major agar kontrol operasional tetap terjaga.";
        }

        return $text;
    }

    private function buildDocumentNumber(Collection $audits, ?string $storeCode, array $filters): string
    {
        if ($filters['mode'] === 'audit' && $audits->count() === 1) {
            return str_replace('AUD/', 'LHP/', $audits->first()->audit_number);
        }

        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($storeCode ?: 'UNIT')));
        $dateRef = $filters['end_date']
            ? Carbon::parse($filters['end_date'])
            : ($audits->last()?->audit_date ? Carbon::parse($audits->last()->audit_date) : now());

        return sprintf('LHP/%s/%s/%s', $dateRef->format('Y'), $dateRef->format('m'), $code ?: 'UNIT');
    }

    private function teamNames(Audit $audit): string
    {
        $names = collect([$audit->auditor?->name])
            ->merge($audit->auditors?->pluck('name') ?? [])
            ->filter()
            ->unique()
            ->values();

        return $names->isEmpty() ? '—' : $names->implode(', ');
    }

    private function severityLabel(?string $severity): string
    {
        return match (strtoupper((string) $severity)) {
            'MAJOR', 'CRITICAL'    => 'Major',
            'MEDIUM'               => 'Medium',
            'CONTINUOUS'           => 'Continuous',
            'KESESUAIAN'           => 'Kesesuaian',
            'MINOR', 'OBSERVATION' => 'Minor',
            default                => $severity ?: 'Minor',
        };
    }

    private function statusLabel(?string $status): string
    {
        return match (strtoupper((string) $status)) {
            Finding::STATUS_OPEN                 => 'Open',
            Finding::STATUS_IN_PROGRESS          => 'In Progress',
            Finding::STATUS_WAITING_VERIFICATION => 'Waiting Review',
            Finding::STATUS_VERIFIED             => 'Verified',
            Finding::STATUS_CLOSED               => 'Closed',
            default                              => $status ?: 'Open',
        };
    }

    public function resolveExportData(array $compiled, array $overrides = []): array
    {
        $meta = $compiled['meta'];
        $entityId = $this->positiveInt($overrides['business_entity_id'] ?? null)
            ?? $this->positiveInt($meta['entity']['id'] ?? null);
        $entityModel = $entityId ? BusinessEntity::active()->find($entityId) : null;

        $auditeeSign = ($overrides['auditee_sign'] ?? '') !== '' ? $overrides['auditee_sign'] : $meta['auditee_pic'];

        $rawSigns = $overrides['auditee_signs'] ?? null;
        if (is_string($rawSigns)) {
            $decoded = json_decode($rawSigns, true);
            $rawSigns = is_array($decoded) ? $decoded : null;
        }

        $auditeeSigns = [];
        if (is_array($rawSigns)) {
            foreach ($rawSigns as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $name = trim((string) ($item['name'] ?? ''));
                $role = trim((string) ($item['role'] ?? 'Pimpinan Unit')) ?: 'Pimpinan Unit';
                if ($name !== '' || $role !== '') {
                    $auditeeSigns[] = ['role' => $role, 'name' => $name !== '' ? $name : ' '];
                }
            }
        }

        if (empty($auditeeSigns)) {
            $auditeeSigns = [['role' => 'Pimpinan Unit', 'name' => $auditeeSign]];
        }

        return [
            'document_number' => ($overrides['document_number'] ?? '') !== '' ? $overrides['document_number'] : $meta['document_number'],
            'conclusion'      => ($overrides['conclusion'] ?? '') !== '' ? $overrides['conclusion'] : $compiled['default_conclusion'],
            'auditor_sign'    => ($overrides['auditor_sign'] ?? '') !== '' ? $overrides['auditor_sign'] : $meta['auditors_label'],
            'reviewer_sign'   => ($overrides['reviewer_sign'] ?? '') !== '' ? $overrides['reviewer_sign'] : $meta['coordinator_name'],
            'auditee_sign'    => $auditeeSigns[0]['name'],
            'auditee_signs'   => $auditeeSigns,
            'entity'          => $entityModel?->toLetterheadArray() ?? ($meta['entity'] ?? null),
            'entity_model'    => $entityModel,
        ];
    }

    public function exportFilename(string $storeName, string $docNumber, string $extension): string
    {
        $sanitize = static function (string $value, string $fallback): string {
            $clean = preg_replace('/[^A-Za-z0-9_-]+/', '_', $value);

            return trim((string) $clean, '_') ?: $fallback;
        };

        return sprintf('LHP_%s_%s.%s', $sanitize($storeName, 'Unit'), $sanitize($docNumber, 'Dokumen'), $extension);
    }

    private function positiveInt(mixed $value): ?int
    {
        return (is_numeric($value) && (int) $value > 0) ? (int) $value : null;
    }

    private function validDate(mixed $value): ?string
    {
        $str = trim((string) ($value ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $str)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
