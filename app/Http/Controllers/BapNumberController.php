<?php

namespace App\Http\Controllers;

use App\Models\BapNumber;
use App\Models\BusinessEntity;
use App\Models\Store;
use App\Models\User;
use App\Services\BapNumberExcelExportService;
use App\Support\PublicAssetHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BapNumberController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'search'          => trim((string) $request->input('search', '')),
            'business_entity' => trim((string) $request->input('business_entity', '')),
            'status'          => trim((string) $request->input('status', '')),
            'so_result_type'  => trim((string) $request->input('so_result_type', '')),
            'sort_by'         => (string) $request->input('sort_by', 'business_entity'),
            'sort_dir'        => strtolower((string) $request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc',
        ];

        $query = $this->filteredQuery($filters);
        $records = $query->get();

        $summary = [
            'total'         => $records->count(),
            'pending'       => $records->where('status', BapNumber::STATUS_PENDING)->count(),
            'selesai'       => $records->where('status', BapNumber::STATUS_SELESAI)->count(),
            'total_nominal' => (float) $records->sum(fn ($r) => (float) ($r->nominal ?? 0)),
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

        // Compute max bap_number per (primary_business_entity, year) including soft-deleted
        // so the form can auto-suggest the next sequence for any selected entity + year.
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

        return Inertia::render('BapNumbers/Index', [
            'items'      => $records->map(fn (BapNumber $item) => $this->serializeItem($item))->values(),
            'summary'    => $summary,
            'filters'    => $filters,
            'options'    => [
                'businessEntities' => $entityNames,
                'entityCodes'      => $entityCodes,
                'maxNumbers'       => $maxNumbers,
                'soResultTypes'    => BapNumber::SO_RESULT_TYPES,
                'stores'           => $stores,
                'picSuggestions'   => $picSuggestions,
            ],
            'defaultPic' => $request->user()?->name ?? '',
            'today'      => Carbon::now()->format('Y-m-d'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateAndNormalize($request);

        $attachmentPath = null;
        $attachmentName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentPath = PublicAssetHelper::storeFile($file, 'bap-number-attachments');
            $attachmentName = $file->getClientOriginalName();
        }

        BapNumber::create([
            'bap_date'                => $data['bap_date'],
            'business_entities'       => $data['business_entities'],
            'primary_business_entity' => $data['primary_business_entity'],
            'bap_number'              => $data['bap_number'],
            'formatted_bap_number'    => $data['formatted_bap_number'],
            'pic'                     => $data['pic'],
            'store_code'              => $data['store_code'],
            'purpose'                 => $data['purpose'],
            'so_result_types'         => $data['so_result_types'],
            'nominal'                 => $data['nominal'],
            'status'                  => $data['status'],
            'attachment_path'         => $attachmentPath,
            'attachment_name'         => $attachmentName,
            'created_by'              => $request->user()?->id,
        ]);

        return redirect()->back()->with('success', 'Nomor BAP Audit berhasil ditambahkan.');
    }

    public function update(Request $request, BapNumber $bapNumber): RedirectResponse
    {
        $data = $this->validateAndNormalize($request);

        $attachmentPath = $bapNumber->attachment_path;
        $attachmentName = $bapNumber->attachment_name;

        if ($request->boolean('remove_attachment') && !$request->hasFile('attachment')) {
            PublicAssetHelper::delete($attachmentPath);
            $attachmentPath = null;
            $attachmentName = null;
        }

        if ($request->hasFile('attachment')) {
            PublicAssetHelper::delete($attachmentPath);
            $file = $request->file('attachment');
            $attachmentPath = PublicAssetHelper::storeFile($file, 'bap-number-attachments');
            $attachmentName = $file->getClientOriginalName();
        }

        $bapNumber->update([
            'bap_date'                => $data['bap_date'],
            'business_entities'       => $data['business_entities'],
            'primary_business_entity' => $data['primary_business_entity'],
            'bap_number'              => $data['bap_number'],
            'formatted_bap_number'    => $data['formatted_bap_number'],
            'pic'                     => $data['pic'],
            'store_code'              => $data['store_code'],
            'purpose'                 => $data['purpose'],
            'so_result_types'         => $data['so_result_types'],
            'nominal'                 => $data['nominal'],
            'status'                  => $data['status'],
            'attachment_path'         => $attachmentPath,
            'attachment_name'         => $attachmentName,
        ]);

        return redirect()->back()->with('success', 'Nomor BAP Audit berhasil diperbarui.');
    }

    public function destroy(BapNumber $bapNumber): RedirectResponse
    {
        $bapNumber->delete();

        return redirect()->back()->with('success', 'Data Nomor BAP Audit berhasil dihapus.');
    }

    public function exportExcel(Request $request, BapNumberExcelExportService $exportService): BinaryFileResponse
    {
        $filters = [
            'search'          => trim((string) $request->input('search', '')),
            'business_entity' => trim((string) $request->input('business_entity', '')),
            'status'          => trim((string) $request->input('status', '')),
            'so_result_type'  => trim((string) $request->input('so_result_type', '')),
            'sort_by'         => (string) $request->input('sort_by', 'business_entity'),
            'sort_dir'        => strtolower((string) $request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc',
        ];

        $records = $this->filteredQuery($filters)->get();

        return $exportService->export($records, $filters);
    }

    /**
     * @param  array<string, string>  $filters
     */
    private function filteredQuery(array $filters): Builder
    {
        $query = BapNumber::query()->with('creator:id,name');

        if ($filters['search'] !== '') {
            $term = '%' . $filters['search'] . '%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('formatted_bap_number', 'like', $term)
                    ->orWhere('primary_business_entity', 'like', $term)
                    ->orWhere('business_entities', 'like', $term)
                    ->orWhere('pic', 'like', $term)
                    ->orWhere('store_code', 'like', $term)
                    ->orWhere('purpose', 'like', $term)
                    ->orWhere('so_result_types', 'like', $term)
                    ->orWhere('attachment_name', 'like', $term);
            });
        }

        if ($filters['business_entity'] !== '') {
            $entity = $filters['business_entity'];
            $query->where(function (Builder $q) use ($entity) {
                $q->where('primary_business_entity', $entity)
                    ->orWhereJsonContains('business_entities', $entity);
            });
        }

        if ($filters['status'] !== '' && in_array($filters['status'], [BapNumber::STATUS_PENDING, BapNumber::STATUS_SELESAI], true)) {
            $query->where('status', $filters['status']);
        }

        if ($filters['so_result_type'] !== '') {
            $query->whereJsonContains('so_result_types', $filters['so_result_type']);
        }

        $dir = $filters['sort_dir'] === 'desc' ? 'desc' : 'asc';

        match ($filters['sort_by']) {
            'bap_date'   => $query->orderBy('bap_date', $dir)->orderBy('id', $dir),
            'bap_number' => $query->orderBy('bap_number', $dir)->orderBy('primary_business_entity', 'asc'),
            'nominal'    => $query->orderBy('nominal', $dir)->orderBy('primary_business_entity', 'asc'),
            default      => $query->orderBy('primary_business_entity', $dir)->orderBy('bap_number', 'asc')->orderBy('bap_date', 'asc'),
        };

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAndNormalize(Request $request): array
    {
        $rawEntities = $request->input('business_entities');
        if (is_string($rawEntities)) {
            $decoded = json_decode($rawEntities, true);
            $request->merge(['business_entities' => is_array($decoded) ? $decoded : []]);
        }

        $rawSoTypes = $request->input('so_result_types');
        if (is_string($rawSoTypes)) {
            $decoded = json_decode($rawSoTypes, true);
            $request->merge(['so_result_types' => is_array($decoded) ? $decoded : []]);
        }

        $validated = $request->validate([
            'bap_date'             => ['required', 'date'],
            'business_entities'    => ['required', 'array', 'min:1', 'max:4'],
            'business_entities.*'  => ['required', 'string', 'max:150'],
            'bap_number'           => ['nullable', 'integer', 'min:1', 'max:999999'],
            'formatted_bap_number' => ['nullable', 'string', 'max:150'],
            'pic'                  => ['required', 'string', 'max:150'],
            'store_code'           => ['nullable', 'string', 'max:60'],
            'purpose'              => ['required', 'string', 'max:255'],
            'so_result_types'      => ['nullable', 'array'],
            'so_result_types.*'    => ['string', 'max:80'],
            'nominal'              => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'status'               => ['required', 'in:PENDING,SELESAI'],
            'attachment'           => ['nullable', 'file', 'mimes:xlsx,xls,doc,docx,pdf,jpg,jpeg,png,webp', 'max:10240'],
            'remove_attachment'    => ['nullable', 'boolean'],
        ], [
            'business_entities.required' => 'Pilih minimal 1 Badan Usaha.',
            'business_entities.min'      => 'Pilih minimal 1 Badan Usaha.',
            'business_entities.max'      => 'Maksimal pilih 4 Badan Usaha.',
            'attachment.mimes'           => 'Lampiran harus berupa file Excel (.xlsx/.xls), Word (.doc/.docx), PDF, atau gambar.',
            'attachment.max'             => 'Ukuran file lampiran maksimal 10 MB.',
        ]);

        $entities = array_values(array_unique(array_filter(array_map(
            fn ($v) => trim((string) $v),
            $validated['business_entities']
        ))));

        $soTypes = array_values(array_unique(array_filter(array_map(
            fn ($v) => trim((string) $v),
            $validated['so_result_types'] ?? []
        ))));

        $primaryEntity = $entities[0];
        $date = Carbon::parse($validated['bap_date']);
        $bapNumber = !empty($validated['bap_number'])
            ? (int) $validated['bap_number']
            : BapNumber::nextNumberForEntity($primaryEntity, $date->year);

        $formattedNumber = trim((string) ($validated['formatted_bap_number'] ?? ''));
        if ($formattedNumber === '') {
            $entityModel = BusinessEntity::where('name', $primaryEntity)->first();
            $letterCode = $entityModel ? $entityModel->letterCode() : 'IA';
            $formattedNumber = BapNumber::formatNumberString($bapNumber, $letterCode, $date);
        }

        return [
            'bap_date'                => $date->format('Y-m-d'),
            'business_entities'       => $entities,
            'primary_business_entity' => $primaryEntity,
            'bap_number'              => $bapNumber,
            'formatted_bap_number'    => $formattedNumber,
            'pic'                     => trim((string) $validated['pic']),
            'store_code'              => filled($validated['store_code'] ?? null) ? strtoupper(trim((string) $validated['store_code'])) : null,
            'purpose'                 => trim((string) $validated['purpose']),
            'so_result_types'         => $soTypes,
            'nominal'                 => isset($validated['nominal']) && $validated['nominal'] !== '' ? (float) $validated['nominal'] : 0,
            'status'                  => $validated['status'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeItem(BapNumber $item): array
    {
        return [
            'id'                      => $item->id,
            'bap_date'                => $item->bap_date?->format('Y-m-d'),
            'bap_date_display'        => $item->bap_date?->format('d/m/Y'),
            'business_entities'       => is_array($item->business_entities) ? $item->business_entities : [],
            'primary_business_entity' => $item->primary_business_entity,
            'bap_number'              => (int) $item->bap_number,
            'formatted_bap_number'    => $item->formatted_bap_number,
            'pic'                     => $item->pic,
            'store_code'              => $item->store_code,
            'purpose'                 => $item->purpose,
            'so_result_types'         => is_array($item->so_result_types) ? $item->so_result_types : [],
            'nominal'                 => (float) ($item->nominal ?? 0),
            'status'                  => $item->status,
            'status_label'            => $item->statusLabel(),
            'attachment_name'         => $item->attachment_name,
            'attachment_url'          => $item->attachmentUrl(),
            'creator_name'            => $item->creator?->name,
        ];
    }
}
