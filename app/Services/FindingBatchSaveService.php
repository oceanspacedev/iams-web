<?php

namespace App\Services;

use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\Finding;
use App\Models\Sop;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FindingBatchSaveService
{
    /**
     * Definisi 3 template checklist temuan khusus Audit Operasional & Virtual.
     *
     * @return array<int, array{key: string, label: string, subtitle: string, items: array<int, string>}>
     */
    public function templatesPayload(): array
    {
        return [
            [
                'key'      => 'retail_csn',
                'label'    => 'Toko Retail / Auto EV / CSN / C+',
                'subtitle' => 'Template temuan toko retail reguler, Auto EV, CSN & C+',
                'items'    => [
                    'Stock Opname',
                    'Klerikal',
                    'Setruk Penjualan',
                    'Koreksi Imei',
                    'Buku Customer, COD, TO',
                    'Penjualan Langsung/COD/Leasing',
                    'Alokasi Gudang/TO/Retur Barang',
                    'Monitoring LDU',
                    'Monitoring HP CP & DC',
                    'Visibility',
                    'IC BIC',
                    'Asset',
                ],
            ],
            [
                'key'      => 'virtual',
                'label'    => 'Virtual',
                'subtitle' => 'Template temuan khusus audit virtual (Virtual Full / Qty)',
                'items'    => [
                    'Stock Opname',
                    'Klerikal',
                    'Visibility',
                ],
            ],
            [
                'key'      => 'toko_mas',
                'label'    => 'TOKO MAS',
                'subtitle' => 'Template temuan khusus unit Toko Mas',
                'items'    => [
                    'Stock Opname',
                    'Klerikal',
                    'Setruk Penjualan',
                    'Koreksi Barcode',
                    'Laporan Hancur Barang',
                    'Laporan Batal Penjualan',
                    'Laporan Batal Pembelian',
                    'Visibility',
                ],
            ],
        ];
    }

    /**
     * Tentukan template default otomatis berdasarkan kategori audit, tipe audit, dan unit/toko.
     */
    public function detectDefaultTemplateKey(Audit $audit): ?string
    {
        $audit->loadMissing(['category', 'store']);

        $catName = strtolower((string) ($audit->category?->name ?? ''));
        $auditType = strtolower((string) ($audit->audit_type ?? ''));
        $storeName = strtolower((string) ($audit->store?->name ?? ''));
        $storeEntity = strtolower((string) ($audit->store?->business_entity ?? ''));

        if (str_contains($catName, 'virtual') || str_contains($auditType, 'virtual')) {
            return 'virtual';
        }

        if (str_contains($catName, 'operasional') || str_contains($catName, 'operational')) {
            if (trim($storeEntity) === 'toko mas' || preg_match('/\btoko\s*mas\b/i', $storeName)) {
                return 'toko_mas';
            }

            return 'retail_csn';
        }

        return null;
    }

    /**
     * Props standar untuk halaman Create / Template Finding.
     */
    public function createProps(Audit $audit, ?string $routePrefix = null): array
    {
        $user = request()->user();
        $monitoredCatIds = $user?->monitoredCategoryIds() ?? [];
        $isAssignedAuditor = $user && $user->isAuditor() && (
            (int) $audit->auditor_id === (int) $user->id
            || $audit->auditors()->where('users.id', $user->id)->exists()
        );
        abort_if(
            !$isAssignedAuditor
                && !empty($monitoredCatIds)
                && $audit->category_id
                && !$user->monitorsAuditCategory((int) $audit->category_id),
            403
        );

        $audit->load(['store', 'category', 'findings.actionPlan']);

        $existingFindings = $audit->findings
            ->sortBy('id')
            ->values()
            ->map(fn (Finding $f) => [
                'id'                 => $f->id,
                'finding_topic'      => $f->finding_topic,
                'status'             => $f->status,
                'severity'           => $f->severity,
                'is_severity_locked' => (bool) $f->is_severity_locked,
                'loss_amount'        => $f->loss_amount,
                'surplus_amount'     => $f->surplus_amount,
                'finding'            => $f->finding,
                'auditor_opinion'    => $f->auditor_opinion,
                'recommendation'     => $f->recommendation,
                'sop_id'             => $f->sop_id,
            ])
            ->all();

        $props = [
            'audit'              => $audit->only(['id', 'audit_number', 'audit_type', 'store', 'category', 'category_id']),
            'categories'         => AuditCategory::active()
                ->when(!empty($monitoredCatIds), fn ($q) => $q->whereIn('id', $monitoredCatIds))
                ->orderBy('name')
                ->get(['id', 'name', 'audit_types', 'finding_topics']),
            'sops'               => Sop::active()->orderBy('code')->get(['id', 'code', 'title']),
            'findingTemplates'   => $this->templatesPayload(),
            'defaultTemplateKey' => $this->detectDefaultTemplateKey($audit),
            'existingFindings'   => $existingFindings,
        ];

        if ($routePrefix !== null) {
            $props['routePrefix'] = $routePrefix;
        }

        return $props;
    }

    /**
     * Simpan atau perbarui temuan secara massal dari checklist matriks Operasional & Virtual.
     *
     * @return array{created: int, updated: int}
     */
    public function handleBatchStore(Request $request, Audit $audit, User $user): array
    {
        $validated = $request->validate([
            'category_id'                  => 'required|exists:audit_categories,id',
            'rows'                         => 'required|array|min:1',
            'rows.*.existing_finding_id'   => 'nullable|integer',
            'rows.*.finding_topic'         => 'required|string|max:150',
            'rows.*.status'                => 'required|in:OPEN,CLOSED',
            'rows.*.severity'              => Finding::VALIDATION_RULE_SEVERITY,
            'rows.*.loss_amount'           => 'nullable|numeric|min:0',
            'rows.*.surplus_amount'        => 'nullable|numeric|min:0',
            'rows.*.finding'               => 'nullable|string',
            'rows.*.recommendation'        => 'nullable|string',
            'rows.*.auditor_opinion'       => 'nullable|string',
            'rows.*.sop_id'                => 'nullable|exists:sops,id',
        ]);

        $categoryId = (int) $validated['category_id'];
        $created = 0;
        $updated = 0;
        $newFindingsToNotify = [];

        DB::transaction(function () use ($audit, $user, $categoryId, $validated, &$created, &$updated, &$newFindingsToNotify) {
            foreach ($validated['rows'] as $row) {
                $topic = trim((string) $row['finding_topic']);
                $severity = $row['severity'];
                $status = $row['status'];
                $lossAmount = isset($row['loss_amount']) && $row['loss_amount'] !== '' ? (float) $row['loss_amount'] : 0;
                $surplusAmount = isset($row['surplus_amount']) && $row['surplus_amount'] !== '' ? (float) $row['surplus_amount'] : 0;
                $description = trim((string) ($row['finding'] ?? ''));
                $recommendation = trim((string) ($row['recommendation'] ?? ''));
                $opinion = filled($row['auditor_opinion'] ?? null) ? trim((string) $row['auditor_opinion']) : null;
                $sopId = !empty($row['sop_id']) ? (int) $row['sop_id'] : null;

                if ($description === '') {
                    $description = $severity === Finding::SEVERITY_KESESUAIAN
                        ? "Sesuai — Tidak ada temuan ({$topic})"
                        : $topic;
                }

                if ($recommendation === '') {
                    $recommendation = $severity === Finding::SEVERITY_KESESUAIAN
                        ? 'Pertahankan pelaksanaan sesuai SOP.'
                        : 'Lakukan perbaikan dan monitoring sesuai ketentuan SOP.';
                }

                $existing = !empty($row['existing_finding_id'])
                    ? $audit->findings()->whereKey((int) $row['existing_finding_id'])->first()
                    : null;

                if ($existing) {
                    $payload = [
                        'category_id'     => $categoryId,
                        'finding_topic'   => $topic,
                        'sop_id'          => $sopId,
                        'finding'         => $description,
                        'loss_amount'     => $lossAmount,
                        'surplus_amount'  => $surplusAmount,
                        'auditor_opinion' => $opinion,
                        'recommendation'  => $recommendation,
                        'status'          => $status,
                    ];

                    if (!$existing->is_severity_locked) {
                        $payload['severity'] = $severity;
                    }

                    $existing->update($payload);
                    if (!$existing->actionPlan) {
                        $existing->actionPlan()->create(['status' => $status === Finding::STATUS_CLOSED ? 'COMPLETED' : 'OPEN']);
                    }
                    if (!$existing->followUp) {
                        $existing->followUp()->create([]);
                    }
                    $updated++;
                } else {
                    $finding = $audit->findings()->create([
                        'category_id'     => $categoryId,
                        'finding_topic'   => $topic,
                        'sop_id'          => $sopId,
                        'finding'         => $description,
                        'loss_amount'     => $lossAmount,
                        'surplus_amount'  => $surplusAmount,
                        'auditor_opinion' => $opinion,
                        'recommendation'  => $recommendation,
                        'severity'        => $severity,
                        'status'          => $status,
                    ]);

                    $finding->actionPlan()->create([
                        'status' => $status === Finding::STATUS_CLOSED ? 'COMPLETED' : 'OPEN',
                    ]);
                    $finding->followUp()->create([]);

                    if ($severity !== Finding::SEVERITY_KESESUAIAN && $status === Finding::STATUS_OPEN) {
                        $newFindingsToNotify[] = $finding;
                    }
                    $created++;
                }
            }

            $audit->recordActingAuditor($user);
        });

        foreach ($newFindingsToNotify as $finding) {
            try {
                WhatsAppService::notifyFindingCreated($finding);
            } catch (\Throwable $e) {
                Log::warning('WhatsApp notifyFindingCreated batch failed: ' . $e->getMessage());
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
        ];
    }
}
