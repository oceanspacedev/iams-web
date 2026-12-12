<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\Bap;
use App\Models\BapNumber;
use App\Models\BusinessEntity;
use App\Models\Store;
use App\Models\User;
use App\Services\BapCheckerRegistryService;
use App\Support\PublicAssetHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BapController extends Controller
{
    private const ID_DAYS = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    private const ID_MONTHS = [
        1  => 'Januari',
        2  => 'Februari',
        3  => 'Maret',
        4  => 'April',
        5  => 'Mei',
        6  => 'Juni',
        7  => 'Juli',
        8  => 'Agustus',
        9  => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public function index(Request $request, BapCheckerRegistryService $registry): Response
    {
        $search = trim((string) $request->query('search', ''));
        $entityId = is_numeric($request->query('business_entity_id')) ? (int) $request->query('business_entity_id') : null;

        $query = $this->scopedBapQuery($request->user())
            ->with(['businessEntity', 'store', 'audit', 'creator'])
            ->orderByDesc('bap_date')
            ->orderByDesc('id');

        if ($entityId) {
            $query->where('business_entity_id', $entityId);
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('location_label', 'like', "%{$search}%")
                    ->orWhere('auditor_name', 'like', "%{$search}%")
                    ->orWhereHas('store', fn ($sq) => $sq->where('name', 'like', "%{$search}%"));
            });
        }

        $baps = $query->get()->map(fn (Bap $bap) => [
            'id'                   => $bap->id,
            'number'               => $bap->number,
            'bap_date'             => $bap->bap_date?->format('Y-m-d'),
            'bap_date_label'       => $bap->bap_date ? $this->formatIndonesianDate($bap->bap_date) : '—',
            'subject'              => $bap->subject,
            'location_label'       => $bap->location_label,
            'city'                 => $bap->city,
            'business_entity_name' => $bap->businessEntity?->letterheadName() ?? $bap->custom_entity_name ?? '—',
            'store_name'           => $bap->store?->name ?? ($bap->location_label ?: '—'),
            'audit_number'         => $bap->audit?->audit_number,
            'total_loss'           => (float) $bap->total_loss,
            'responsibles_count'   => count($bap->responsibles ?? []),
            'auditor_name'         => $bap->auditor_name,
        ])->values();

        $entities = BusinessEntity::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (BusinessEntity $e) => [
                'id'   => $e->id,
                'name' => $e->name,
            ]);

        return Inertia::render('Bap/Index', [
            'baps'     => $baps,
            'entities' => $entities,
            'filters'  => [
                'search'             => $search,
                'business_entity_id' => $entityId ? (string) $entityId : '',
            ],
            'registry' => $registry->buildIndexData($request)['payload'],
        ]);
    }

    public function create(Request $request): Response
    {
        $year = (int) now()->format('Y');

        return Inertia::render('Bap/Form', [
            'bap'                => null,
            'nextSequence'       => Bap::nextSequenceForYear($year),
            'defaultAuditorName' => $request->user()->name,
            'options'            => $this->formOptions($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateAndNormalize($request);

        $date = Carbon::parse($data['bap_date']);
        $year = (int) $date->format('Y');
        $sequence = Bap::nextSequenceForYear($year);

        $entity = !empty($data['business_entity_id']) ? BusinessEntity::find($data['business_entity_id']) : null;
        $letterCode = $entity?->letterCode() ?? ($data['custom_entity_code'] ?: 'IA');
        $number = filled($data['number'])
            ? $data['number']
            : Bap::formatNumber($sequence, $letterCode, $date);

        $signaturePath = $request->hasFile('auditor_signature')
            ? PublicAssetHelper::storeImage($request->file('auditor_signature'), 'bap-signatures')
            : null;

        $bap = Bap::create([
            'number'                 => $number,
            'sequence'               => $sequence,
            'year'                   => $year,
            'business_entity_id'     => $data['business_entity_id'],
            'custom_entity_name'     => $data['business_entity_id'] ? null : $data['custom_entity_name'],
            'custom_entity_code'     => $data['business_entity_id'] ? null : $data['custom_entity_code'],
            'custom_entity_address'  => $data['business_entity_id'] ? null : $data['custom_entity_address'],
            'custom_entity_phone'    => $data['business_entity_id'] ? null : $data['custom_entity_phone'],
            'store_id'               => $data['store_id'],
            'audit_id'               => $data['audit_id'],
            'subject'                => $data['subject'],
            'location_label'         => $data['location_label'],
            'bap_date'               => $data['bap_date'],
            'city'                   => $data['city'],
            'intro_text'             => $data['intro_text'],
            'finding_text'           => $data['finding_text'],
            'table_template'         => $data['table_template'],
            'item_groups'            => $data['item_groups'],
            'total_loss'             => $data['total_loss'],
            'loss_narrative'         => $data['loss_narrative'],
            'responsibles'           => $data['responsibles'],
            'auditor_name'           => $data['auditor_name'],
            'auditor_position'       => $data['auditor_position'],
            'auditor_signature_path' => $signaturePath,
            'created_by'             => $request->user()->id,
        ]);

        BapNumber::syncFromBap($bap);

        return redirect()
            ->route('bap.show', $bap)
            ->with('success', "BAP {$bap->number} berhasil disimpan.");
    }

    public function show(Request $request, Bap $bap): Response
    {
        $this->authorizeAccess($request->user(), $bap);
        $bap->load(['businessEntity', 'store', 'audit', 'creator']);

        return Inertia::render('Bap/Show', [
            'bap' => $this->serializeBap($bap),
        ]);
    }

    public function edit(Request $request, Bap $bap): Response
    {
        $this->authorizeAccess($request->user(), $bap);
        $bap->load(['businessEntity', 'store', 'audit']);

        return Inertia::render('Bap/Form', [
            'bap'                => $this->serializeBap($bap),
            'nextSequence'       => $bap->sequence,
            'defaultAuditorName' => $request->user()->name,
            'options'            => $this->formOptions($request->user()),
        ]);
    }

    public function update(Request $request, Bap $bap): RedirectResponse
    {
        $this->authorizeAccess($request->user(), $bap);
        $data = $this->validateAndNormalize($request, $bap->id);

        $signaturePath = $bap->auditor_signature_path;
        if ($request->boolean('remove_signature') && !$request->hasFile('auditor_signature')) {
            PublicAssetHelper::delete($signaturePath);
            $signaturePath = null;
        }
        if ($request->hasFile('auditor_signature')) {
            PublicAssetHelper::delete($signaturePath);
            $signaturePath = PublicAssetHelper::storeImage($request->file('auditor_signature'), 'bap-signatures');
        }

        $date = Carbon::parse($data['bap_date']);
        $entity = !empty($data['business_entity_id']) ? BusinessEntity::find($data['business_entity_id']) : null;
        $letterCode = $entity?->letterCode() ?? ($data['custom_entity_code'] ?: 'IA');
        $number = filled($data['number'])
            ? $data['number']
            : Bap::formatNumber($bap->sequence, $letterCode, $date);

        $oldImages = collect($bap->item_groups ?? [])
            ->flatMap(fn ($g) => $g['images'] ?? [])
            ->filter()
            ->all();

        $bap->update([
            'number'                 => $number,
            'year'                   => (int) $date->format('Y'),
            'business_entity_id'     => $data['business_entity_id'],
            'custom_entity_name'     => $data['business_entity_id'] ? null : $data['custom_entity_name'],
            'custom_entity_code'     => $data['business_entity_id'] ? null : $data['custom_entity_code'],
            'custom_entity_address'  => $data['business_entity_id'] ? null : $data['custom_entity_address'],
            'custom_entity_phone'    => $data['business_entity_id'] ? null : $data['custom_entity_phone'],
            'store_id'               => $data['store_id'],
            'audit_id'               => $data['audit_id'],
            'subject'                => $data['subject'],
            'location_label'         => $data['location_label'],
            'bap_date'               => $data['bap_date'],
            'city'                   => $data['city'],
            'intro_text'             => $data['intro_text'],
            'finding_text'           => $data['finding_text'],
            'table_template'         => $data['table_template'],
            'item_groups'            => $data['item_groups'],
            'total_loss'             => $data['total_loss'],
            'loss_narrative'         => $data['loss_narrative'],
            'responsibles'           => $data['responsibles'],
            'auditor_name'           => $data['auditor_name'],
            'auditor_position'       => $data['auditor_position'],
            'auditor_signature_path' => $signaturePath,
        ]);

        $keptImages = collect($data['item_groups'] ?? [])
            ->flatMap(fn ($g) => $g['images'] ?? [])
            ->filter()
            ->all();
        foreach (array_diff($oldImages, $keptImages) as $removedPath) {
            PublicAssetHelper::delete($removedPath);
        }

        BapNumber::syncFromBap($bap->fresh());

        return redirect()
            ->route('bap.show', $bap)
            ->with('success', "BAP {$bap->number} berhasil diperbarui.");
    }

    public function destroy(Request $request, Bap $bap): RedirectResponse
    {
        $this->authorizeAccess($request->user(), $bap);
        $num = $bap->number;

        BapNumber::where('bap_id', $bap->id)->each(function (BapNumber $bn) {
            if (!$bn->is_checked && $bn->status === BapNumber::STATUS_PENDING && $bn->nbhItems()->count() === 0) {
                $bn->delete();
            } else {
                $bn->update(['bap_id' => null]);
            }
        });

        $bap->delete();

        return redirect()
            ->route('bap.index')
            ->with('success', "BAP {$num} berhasil dihapus.");
    }

    public function exportPdf(Request $request, Bap $bap): HttpResponse
    {
        $this->authorizeAccess($request->user(), $bap);
        $bap->load(['businessEntity', 'store', 'audit']);

        $entity = $bap->businessEntity;
        $resolvedEntity = $bap->resolvedEntityData();
        $formattedDate = $bap->bap_date ? $this->formatIndonesianDate($bap->bap_date) : '—';

        $pdfItemGroups = collect($bap->item_groups ?? [])
            ->map(function ($group) {
                $uris = [];
                foreach (($group['images'] ?? []) as $path) {
                    $uri = PublicAssetHelper::dataUri($path);
                    if ($uri) {
                        $uris[] = $uri;
                    }
                }
                $group['image_data_uris'] = $uris;
                return $group;
            })
            ->values()
            ->all();

        $pdf = Pdf::loadView('pdf.bap', [
            'bap'                   => $bap,
            'entityName'            => $resolvedEntity['legal_name'] ?? 'INTERNAL AUDIT',
            'entityAddress'         => $resolvedEntity['address'] ?? null,
            'entityPhone'           => $resolvedEntity['phone'] ?? null,
            'logoDataUri'           => $entity?->logoDataUri(),
            'auditorSignatureUri'   => $bap->auditorSignatureDataUri(),
            'formattedDate'         => $formattedDate,
            'itemGroups'            => $pdfItemGroups,
            'responsibles'          => $bap->responsibles ?? [],
        ])->setOption('isFontSubsettingEnabled', true)->setPaper('a4', 'portrait');

        $safeLoc = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', $bap->store?->name ?: $bap->location_label), '_') ?: 'Unit';
        $safeNum = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', $bap->number), '_') ?: 'BAP';
        $filename = "BAP_{$safeLoc}_{$safeNum}.pdf";

        if ($request->boolean('inline')) {
            return $pdf->stream($filename);
        }

        return $pdf->download($filename);
    }

    private function scopedBapQuery(User $user): Builder
    {
        $query = Bap::query();

        if (!$user->hasAnyRole(['admin', 'chief', 'coordinator', 'asmen'])) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhereHas('audit', fn ($aq) => $aq->forAuditor($user->id));
            });
        }

        return $query;
    }

    private function authorizeAccess(User $user, Bap $bap): void
    {
        if ($user->hasAnyRole(['admin', 'chief', 'coordinator', 'asmen'])) {
            return;
        }

        $isOwner = $bap->created_by === $user->id;
        $isAssignedAudit = $bap->audit_id
            && Audit::forAuditor($user->id)->where('id', $bap->audit_id)->exists();

        abort_unless($isOwner || $isAssignedAudit, 403, 'Anda tidak memiliki akses ke BAP ini.');
    }

    private function formOptions(User $user): array
    {
        $entities = BusinessEntity::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (BusinessEntity $e) => [
                'id'                      => $e->id,
                'name'                    => $e->name,
                'legal_name'              => $e->letterheadName(),
                'letter_code'             => $e->letterCode(),
                'address'                 => $e->address,
                'phone'                   => $e->phone,
                'logo_url'                => $e->logoUrl(),
                'has_complete_letterhead' => $e->hasCompleteLetterhead(),
            ])->values();

        $stores = Store::active()
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'business_entity', 'area', 'regional', 'type'])
            ->map(fn (Store $s) => [
                'id'              => $s->id,
                'code'            => $s->code,
                'name'            => $s->name,
                'business_entity' => $s->business_entity,
                'area'            => $s->area,
                'regional'        => $s->regional,
                'type'            => $s->type,
            ])->values();

        $auditQuery = Audit::query()
            ->with(['store', 'auditor', 'auditors'])
            ->withSum('findings as total_loss_sum', 'loss_amount')
            ->orderByDesc('audit_date')
            ->orderByDesc('id');

        if (!$user->hasAnyRole(['admin', 'chief', 'coordinator', 'asmen'])) {
            $auditQuery->forAuditor($user->id);
        }

        $audits = $auditQuery->limit(100)->get()->map(function (Audit $a) {
            $auditorName = $a->auditor?->name
                ?? $a->auditors?->first()?->name
                ?? '';

            return [
                'id'              => $a->id,
                'audit_number'    => $a->audit_number,
                'store_id'        => $a->store_id,
                'store_name'      => $a->store?->name ?? '—',
                'store_code'      => $a->store?->code ?? '',
                'store_area'      => $a->store?->area ?? '',
                'store_regional'  => $a->store?->regional ?? '',
                'business_entity' => $a->store?->business_entity ?? '',
                'audit_date'      => $a->audit_date?->format('Y-m-d'),
                'audit_date_label'=> $a->audit_date?->format('d M Y') ?? '—',
                'auditor_name'    => $auditorName,
                'total_loss'      => (float) ($a->total_loss_sum ?? 0),
            ];
        })->values();

        return [
            'businessEntities' => $entities,
            'stores'           => $stores,
            'audits'           => $audits,
        ];
    }

    private function validateAndNormalize(Request $request, ?int $ignoreId = null): array
    {
        $rawGroups = $request->input('item_groups');
        if (is_string($rawGroups)) {
            $rawGroups = json_decode($rawGroups, true) ?: [];
        }

        $rawResponsibles = $request->input('responsibles');
        if (is_string($rawResponsibles)) {
            $rawResponsibles = json_decode($rawResponsibles, true) ?: [];
        }

        $rawEntityId = $request->input('business_entity_id');
        $parsedEntityId = is_numeric($rawEntityId) ? (int) $rawEntityId : null;
        $customEntityName = trim((string) $request->input('custom_entity_name', '')) ?: null;
        $customEntityCode = strtoupper(trim((string) $request->input('custom_entity_code', ''))) ?: null;
        $customEntityAddress = trim((string) $request->input('custom_entity_address', '')) ?: null;
        $customEntityPhone = trim((string) $request->input('custom_entity_phone', '')) ?: null;

        $request->merge([
            'number'                => trim((string) $request->input('number', '')),
            'business_entity_id'    => $parsedEntityId,
            'custom_entity_name'    => $parsedEntityId ? null : $customEntityName,
            'custom_entity_code'    => $parsedEntityId ? null : $customEntityCode,
            'custom_entity_address' => $parsedEntityId ? null : $customEntityAddress,
            'custom_entity_phone'   => $parsedEntityId ? null : $customEntityPhone,
            'store_id'              => is_numeric($request->input('store_id')) ? (int) $request->input('store_id') : null,
            'audit_id'              => is_numeric($request->input('audit_id')) ? (int) $request->input('audit_id') : null,
            'subject'               => trim((string) $request->input('subject', '')),
            'location_label'        => trim((string) $request->input('location_label', '')),
            'city'                  => trim((string) $request->input('city', '')),
            'intro_text'            => trim((string) $request->input('intro_text', '')),
            'finding_text'          => trim((string) $request->input('finding_text', '')) ?: null,
            'table_template'        => in_array($request->input('table_template'), ['stock_opname', 'ringkas_kode'], true)
                ? $request->input('table_template')
                : 'stock_opname',
            'loss_narrative'        => trim((string) $request->input('loss_narrative', '')) ?: null,
            'auditor_name'          => trim((string) $request->input('auditor_name', '')),
            'auditor_position'      => trim((string) $request->input('auditor_position', '')) ?: 'Team Internal Audit',
            'item_groups'           => is_array($rawGroups) ? $rawGroups : [],
            'responsibles'          => is_array($rawResponsibles) ? $rawResponsibles : [],
        ]);

        $validated = $request->validate([
            'number'                => ['nullable', 'string', 'max:120', Rule::unique('baps', 'number')->ignore($ignoreId)],
            'business_entity_id'    => ['nullable', 'exists:business_entities,id', 'required_without:custom_entity_name'],
            'custom_entity_name'    => ['nullable', 'string', 'max:200', 'required_without:business_entity_id'],
            'custom_entity_code'    => ['nullable', 'string', 'max:20'],
            'custom_entity_address' => ['nullable', 'string', 'max:255'],
            'custom_entity_phone'   => ['nullable', 'string', 'max:100'],
            'store_id'              => ['nullable', 'exists:stores,id'],
            'audit_id'              => ['nullable', 'exists:audits,id'],
            'subject'               => ['required', 'string', 'max:200'],
            'location_label'        => ['required', 'string', 'max:200'],
            'bap_date'              => ['required', 'date'],
            'city'                  => ['required', 'string', 'max:100'],
            'intro_text'            => ['required', 'string'],
            'finding_text'          => ['nullable', 'string'],
            'table_template'        => ['required', 'in:stock_opname,ringkas_kode'],
            'total_loss'            => ['required', 'numeric', 'min:0'],
            'loss_narrative'        => ['nullable', 'string'],
            'item_groups'           => ['nullable', 'array'],
            'group_images'          => ['nullable', 'array'],
            'group_images.*'        => ['nullable', 'array'],
            'group_images.*.*'      => ['image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'responsibles'          => ['nullable', 'array'],
            'auditor_name'          => ['required', 'string', 'max:150'],
            'auditor_position'      => ['required', 'string', 'max:150'],
            'auditor_signature'     => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_signature'      => ['nullable', 'boolean'],
        ], [
            'business_entity_id.required_without' => 'Badan usaha (kop surat) wajib dipilih atau diketik manual.',
            'custom_entity_name.required_without' => 'Nama badan usaha manual wajib diisi jika tidak memilih dari daftar.',
            'subject.required'            => 'Perihal / subjudul BAP wajib diisi.',
            'location_label.required'     => 'Nama lokasi / toko pada judul BAP wajib diisi.',
            'bap_date.required'           => 'Tanggal BAP wajib diisi.',
            'city.required'               => 'Kota penandatanganan wajib diisi.',
            'intro_text.required'         => 'Paragraf pembuka BAP wajib diisi.',
            'auditor_name.required'       => 'Nama auditor penandatangan wajib diisi.',
            'number.unique'               => 'Nomor BAP tersebut sudah digunakan.',
        ]);

        // Normalize item_groups with deterministic diff & total calculations
        $normalizedGroups = [];
        $itemsLossTotal = 0.0;
        $itemsNetTotal = 0.0;

        foreach (($validated['item_groups'] ?? []) as $gIdx => $group) {
            if (!is_array($group)) {
                continue;
            }
            $label = trim((string) ($group['label'] ?? ''));
            $rows = [];
            foreach (($group['rows'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $itemName = trim((string) ($row['item_name'] ?? ''));
                $itemCode = trim((string) ($row['item_code'] ?? ''));
                if ($itemName === '' && $itemCode === '') {
                    continue;
                }

                $isRingkas = $validated['table_template'] === 'ringkas_kode';
                $sysStock = $isRingkas ? 0 : (int) ($row['system_stock'] ?? 0);
                $realStock = $isRingkas ? 0 : (int) ($row['real_stock'] ?? 0);
                $diff = ($isRingkas || ($sysStock === 0 && $realStock === 0 && isset($row['diff']) && is_numeric($row['diff'])))
                    ? (int) ($row['diff'] ?? 0)
                    : ($realStock - $sysStock);
                $price = max(0, round((float) ($row['price'] ?? 0), 2));
                $rowTotal = round($diff * $price, 2);

                $itemsNetTotal += $rowTotal;
                if ($rowTotal < 0) {
                    $itemsLossTotal += abs($rowTotal);
                }

                $rows[] = [
                    'unit_code'    => trim((string) ($row['unit_code'] ?? '')),
                    'item_code'    => $itemCode ?: '-',
                    'item_name'    => $itemName ?: '-',
                    'imei'         => trim((string) ($row['imei'] ?? '')) ?: '-',
                    'created_date' => trim((string) ($row['created_date'] ?? '')) ?: '-',
                    'system_stock' => $sysStock,
                    'real_stock'   => $realStock,
                    'diff'         => $diff,
                    'price'        => $price,
                    'total'        => $rowTotal,
                ];
            }

            $images = collect($group['images'] ?? [])
                ->filter(fn ($p) => is_string($p) && str_starts_with(trim($p), 'bap-attachments/'))
                ->map(fn ($p) => trim($p))
                ->values()
                ->all();

            $uploadedFiles = $request->file("group_images.{$gIdx}", []);
            if (is_array($uploadedFiles)) {
                foreach ($uploadedFiles as $file) {
                    if ($file) {
                        $images[] = PublicAssetHelper::storeImage($file, 'bap-attachments');
                    }
                }
            }

            if ($label !== '' || !empty($rows) || !empty($images)) {
                $normalizedGroups[] = [
                    'label'  => $label ?: 'RINCIAN ITEM',
                    'rows'   => $rows,
                    'images' => array_values($images),
                ];
            }
        }

        $totalLoss = round((float) $validated['total_loss'], 2);
        if ($totalLoss <= 0) {
            $totalLoss = $itemsNetTotal < 0 ? round(abs($itemsNetTotal), 2) : round($itemsLossTotal, 2);
        }

        // Normalize responsibles & calculate Rp shares cleanly
        $normalizedResponsibles = [];
        foreach (($validated['responsibles'] ?? []) as $person) {
            if (!is_array($person)) {
                continue;
            }
            $name = trim((string) ($person['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $pct = max(0, min(100, (float) ($person['percentage'] ?? 0)));
            $amount = round(($totalLoss * $pct) / 100, 2);

            $normalizedResponsibles[] = [
                'name'       => $name,
                'position'   => trim((string) ($person['position'] ?? '')) ?: 'Staff Toko',
                'percentage' => $pct,
                'amount'     => $amount,
                'sign'       => array_key_exists('sign', $person) ? (bool) $person['sign'] : true,
            ];
        }

        $validated['item_groups'] = $normalizedGroups;
        $validated['total_loss'] = $totalLoss;
        $validated['responsibles'] = $normalizedResponsibles;

        return $validated;
    }

    private function serializeBap(Bap $bap): array
    {
        $resolvedEntity = $bap->resolvedEntityData();

        return [
            'id'                    => $bap->id,
            'number'                => $bap->number,
            'sequence'              => $bap->sequence,
            'year'                  => $bap->year,
            'business_entity_id'    => $bap->business_entity_id,
            'custom_entity_name'    => $bap->custom_entity_name,
            'custom_entity_code'    => $bap->custom_entity_code,
            'custom_entity_address' => $bap->custom_entity_address,
            'custom_entity_phone'   => $bap->custom_entity_phone,
            'store_id'              => $bap->store_id,
            'audit_id'              => $bap->audit_id,
            'subject'               => $bap->subject,
            'location_label'        => $bap->location_label,
            'bap_date'              => $bap->bap_date?->format('Y-m-d'),
            'bap_date_full'         => $bap->bap_date ? $this->formatIndonesianDate($bap->bap_date, true) : '—',
            'bap_date_label'        => $bap->bap_date ? $this->formatIndonesianDate($bap->bap_date) : '—',
            'city'                  => $bap->city,
            'intro_text'            => $bap->intro_text,
            'finding_text'          => $bap->finding_text,
            'table_template'        => $bap->table_template ?: 'stock_opname',
            'item_groups'           => collect($bap->item_groups ?? [])->map(function ($group) {
                $images = array_values(array_filter($group['images'] ?? [], fn ($p) => is_string($p) && $p !== ''));
                $imageUrls = array_values(array_filter(array_map(fn ($p) => PublicAssetHelper::url($p), $images)));
                $group['images'] = $images;
                $group['image_urls'] = $imageUrls;
                return $group;
            })->values()->all(),
            'total_loss'            => (float) $bap->total_loss,
            'loss_narrative'        => $bap->loss_narrative,
            'responsibles'          => $bap->responsibles ?? [],
            'auditor_name'          => $bap->auditor_name,
            'auditor_position'      => $bap->auditor_position,
            'auditor_signature_url' => $bap->auditorSignatureUrl(),
            'entity'                => $resolvedEntity,
            'store_name'            => $bap->store?->name,
            'audit_number'          => $bap->audit?->audit_number,
        ];
    }

    private function formatIndonesianDate(Carbon $date, bool $withDay = false): string
    {
        $month = self::ID_MONTHS[(int) $date->format('n')] ?? $date->format('F');
        $base = $date->format('j') . ' ' . $month . ' ' . $date->format('Y');

        if ($withDay) {
            $day = self::ID_DAYS[(int) $date->dayOfWeek] ?? '';

            return "{$day}, {$base}";
        }

        return $base;
    }
}
