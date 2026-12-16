<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\AuditDocument;
use App\Models\Bap;
use App\Models\BapNumber;
use App\Models\BusinessEntity;
use App\Services\BapCheckerRegistryService;
use App\Services\BapNumberExcelExportService;
use App\Services\LhpCompilerService;
use App\Services\LhpPdfExportService;
use App\Support\PublicAssetHelper;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class BapNumberController extends Controller
{
    public function index(Request $request, BapCheckerRegistryService $registry): Response
    {
        return Inertia::render('BapNumbers/Index', $registry->buildIndexData($request)['payload']);
    }

    public function syncBaps(): RedirectResponse
    {
        $baps = Bap::with(['businessEntity', 'store'])
            ->orderBy('bap_date')
            ->orderBy('id')
            ->get();

        $existingBapIds = BapNumber::whereNotNull('bap_id')->pluck('bap_id')->all();
        $added = 0;

        foreach ($baps as $bap) {
            if (!in_array($bap->id, $existingBapIds, true)) {
                $added++;
            }
            BapNumber::syncFromBap($bap);
        }

        $docs = AuditDocument::where('document_type', 'BAP')
            ->whereHas('audit')
            ->with(['audit.store', 'audit.auditor', 'audit.findings', 'uploader'])
            ->orderBy('id')
            ->get();

        $existingDocIds = BapNumber::whereNotNull('audit_document_id')->pluck('audit_document_id')->all();
        foreach ($docs as $doc) {
            if (!in_array($doc->id, $existingDocIds, true)) {
                $added++;
            }
            BapNumber::syncFromAuditDocument($doc);
        }

        $msg = $added > 0
            ? "{$added} dokumen BAP baru berhasil disinkronkan otomatis ke Nomor BAP Audit."
            : 'Semua dokumen BAP (Buat BAP & Upload Audit) sudah tersinkron di Nomor BAP Audit.';

        return redirect()->back()->with('success', $msg);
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

        $date = Carbon::parse($data['bap_date']);
        $isChecked = $data['status'] === BapNumber::STATUS_SELESAI;

        BapNumber::create([
            'bap_date'                => $data['bap_date'],
            'business_entities'       => $data['business_entities'],
            'primary_business_entity' => $data['primary_business_entity'],
            'bank_burden_entity'      => $data['bank_burden_entity'] ?: $data['primary_business_entity'],
            'salary_burden_entity'    => $data['salary_burden_entity'] ?: ($data['bank_burden_entity'] ?: $data['primary_business_entity']),
            'bap_number'              => $data['bap_number'],
            'formatted_bap_number'    => $data['formatted_bap_number'],
            'pic'                     => $data['pic'],
            'store_code'              => $data['store_code'],
            'location_name'           => $data['location_name'] ?? null,
            'purpose'                 => $data['purpose'],
            'so_result_types'         => $data['so_result_types'],
            'nominal'                 => $data['nominal'],
            'status'                  => $data['status'],
            'is_checked'              => $isChecked,
            'checked_at'              => $isChecked ? now() : null,
            'checked_by'              => $isChecked ? $request->user()?->id : null,
            'period_label'            => $data['period_label'] ?: BapNumber::indonesianMonthUpper($date),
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

        $isChecked = $data['status'] === BapNumber::STATUS_SELESAI;

        $bapNumber->update([
            'bap_date'                => $data['bap_date'],
            'business_entities'       => $data['business_entities'],
            'primary_business_entity' => $data['primary_business_entity'],
            'bank_burden_entity'      => $data['bank_burden_entity'] ?: ($bapNumber->bank_burden_entity ?: $data['primary_business_entity']),
            'salary_burden_entity'    => $data['salary_burden_entity'] ?: ($bapNumber->salary_burden_entity ?: $data['primary_business_entity']),
            'bap_number'              => $data['bap_number'],
            'formatted_bap_number'    => $data['formatted_bap_number'],
            'pic'                     => $data['pic'],
            'store_code'              => $data['store_code'],
            'location_name'           => $data['location_name'] ?? $bapNumber->location_name,
            'purpose'                 => $data['purpose'],
            'so_result_types'         => $data['so_result_types'],
            'nominal'                 => $data['nominal'],
            'status'                  => $data['status'],
            'is_checked'              => $isChecked,
            'checked_at'              => $isChecked ? ($bapNumber->checked_at ?? now()) : null,
            'checked_by'              => $isChecked ? ($bapNumber->checked_by ?? $request->user()?->id) : null,
            'attachment_path'         => $attachmentPath,
            'attachment_name'         => $attachmentName,
        ]);

        return redirect()->back()->with('success', 'Nomor BAP Audit berhasil diperbarui.');
    }

    /**
     * Simpan isian Checker (Badan Usaha, Beban Gaji, Rincian Nama NBH, PIC HRD) sesuai format sheet 10. NBH.
     */
    public function saveChecker(Request $request, BapNumber $bapNumber): RedirectResponse
    {
        $validated = $request->validate([
            'bank_burden_entity'                => ['nullable', 'string', 'max:150'],
            'salary_burden_entity'              => ['nullable', 'string', 'max:150'],
            'so_result_types'                   => ['nullable', 'array'],
            'so_result_types.*'                 => ['string', 'max:80'],
            'store_code'                        => ['nullable', 'string', 'max:255'],
            'location_name'                     => ['nullable', 'string', 'max:200'],
            'refnote'                           => ['nullable', 'string', 'max:200'],
            'receipt_proof'                     => ['nullable', 'string', 'max:10000'],
            'write_off_note'                    => ['nullable', 'string', 'max:150'],
            'nominal'                           => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'nbl_amount'                        => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'nbh_additional_amount'             => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'instruction'                       => ['nullable', 'string', 'max:255'],
            'hrd_pic'                           => ['nullable', 'string', 'max:100'],
            'period_label'                      => ['nullable', 'string', 'max:50'],
            'is_checked'                        => ['boolean'],
            'nbh_items'                         => ['nullable', 'array'],
            'nbh_items.*.nik'                   => ['nullable', 'string', 'max:50'],
            'nbh_items.*.employee_name'         => ['required', 'string', 'max:150'],
            'nbh_items.*.position'              => ['nullable', 'string', 'max:100'],
            'nbh_items.*.percentage'            => ['nullable', 'numeric', 'min:0', 'max:100'],
            'nbh_items.*.amount'                => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'nbh_items.*.salary_burden_entity'  => ['nullable', 'string', 'max:150'],
            'nbh_items.*.hrd_pic'               => ['nullable', 'string', 'max:100'],
            'nbh_items.*.notes'                 => ['nullable', 'string', 'max:255'],
        ], [
            'nbh_items.*.employee_name.required' => 'Nama karyawan pada pembagian tim wajib diisi.',
        ]);

        $isChecked = (bool) ($validated['is_checked'] ?? false);
        $soTypes = array_values(array_unique(array_filter(array_map(
            fn ($v) => trim((string) $v),
            $validated['so_result_types'] ?? []
        ))));

        DB::transaction(function () use ($request, $bapNumber, $validated, $isChecked, $soTypes) {
            $bapNumber->update([
                'bank_burden_entity'    => filled($validated['bank_burden_entity'] ?? null)
                    ? trim((string) $validated['bank_burden_entity'])
                    : null,
                'salary_burden_entity'  => filled($validated['salary_burden_entity'] ?? null)
                    ? trim((string) $validated['salary_burden_entity'])
                    : null,
                'so_result_types'       => $soTypes,
                'store_code'            => filled($validated['store_code'] ?? null)
                    ? strtoupper(trim((string) $validated['store_code']))
                    : null,
                'location_name'         => filled($validated['location_name'] ?? null)
                    ? trim((string) $validated['location_name'])
                    : null,
                'refnote'               => filled($validated['refnote'] ?? null)
                    ? trim((string) $validated['refnote'])
                    : null,
                'receipt_proof'         => filled($validated['receipt_proof'] ?? null)
                    ? trim((string) $validated['receipt_proof'])
                    : null,
                'write_off_note'        => filled($validated['write_off_note'] ?? null)
                    ? trim((string) $validated['write_off_note'])
                    : null,
                'nominal'               => isset($validated['nominal']) && $validated['nominal'] !== ''
                    ? (float) $validated['nominal']
                    : 0,
                'nbl_amount'            => isset($validated['nbl_amount']) && $validated['nbl_amount'] !== ''
                    ? (float) $validated['nbl_amount']
                    : 0,
                'nbh_additional_amount' => isset($validated['nbh_additional_amount']) && $validated['nbh_additional_amount'] !== ''
                    ? (float) $validated['nbh_additional_amount']
                    : 0,
                'instruction'           => filled($validated['instruction'] ?? null)
                    ? trim((string) $validated['instruction'])
                    : null,
                'hrd_pic'               => filled($validated['hrd_pic'] ?? null)
                    ? strtoupper(trim((string) $validated['hrd_pic']))
                    : null,
                'period_label'          => filled($validated['period_label'] ?? null)
                    ? strtoupper(trim((string) $validated['period_label']))
                    : BapNumber::indonesianMonthUpper($bapNumber->bap_date),
                'is_checked'            => $isChecked,
                'status'                => $isChecked ? BapNumber::STATUS_SELESAI : BapNumber::STATUS_PENDING,
                'checked_at'            => $isChecked ? ($bapNumber->checked_at ?? now()) : null,
                'checked_by'            => $isChecked ? ($bapNumber->checked_by ?? $request->user()?->id) : null,
            ]);

            if ($bapNumber->audit_document_id) {
                AuditDocument::whereKey($bapNumber->audit_document_id)
                    ->update(['receipt_proof' => $bapNumber->receipt_proof]);
            }

            $bapNumber->nbhItems()->delete();
            foreach (array_values($validated['nbh_items'] ?? []) as $idx => $row) {
                $name = trim((string) ($row['employee_name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $bapNumber->nbhItems()->create([
                    'sort_order'           => $idx,
                    'nik'                  => filled($row['nik'] ?? null) ? trim((string) $row['nik']) : null,
                    'employee_name'        => $name,
                    'position'             => filled($row['position'] ?? null) ? trim((string) $row['position']) : null,
                    'percentage'           => isset($row['percentage']) && $row['percentage'] !== '' ? (float) $row['percentage'] : null,
                    'amount'               => isset($row['amount']) && $row['amount'] !== '' ? (float) $row['amount'] : 0,
                    'salary_burden_entity' => filled($row['salary_burden_entity'] ?? null)
                        ? trim((string) $row['salary_burden_entity'])
                        : null,
                    'hrd_pic'              => filled($row['hrd_pic'] ?? null)
                        ? strtoupper(trim((string) $row['hrd_pic']))
                        : null,
                    'notes'                => filled($row['notes'] ?? null) ? trim((string) $row['notes']) : null,
                ]);
            }
        });

        return redirect()->back()->with('success', "Data Checker & pembagian tim NBH untuk {$bapNumber->formatted_bap_number} berhasil disimpan.");
    }

    public function destroy(BapNumber $bapNumber): RedirectResponse
    {
        $bapNumber->delete();

        return redirect()->back()->with('success', 'Data Nomor BAP Audit berhasil dihapus.');
    }

    public function exportExcel(
        Request $request,
        BapCheckerRegistryService $registry,
        BapNumberExcelExportService $exportService
    ): BinaryFileResponse {
        $filters = $registry->extractFilters($request);
        $records = $registry->getFilteredRecords($filters);

        if (strtolower((string) $request->query('type', '')) === 'sequence') {
            return $exportService->exportSequence($records, $filters);
        }

        return $exportService->export($records, $filters);
    }

    public function preview(
        Request $request,
        BapNumber $bapNumber,
        LhpCompilerService $lhpCompiler,
        LhpPdfExportService $lhpPdfExporter
    ): SymfonyResponse {
        $docMode = strtolower((string) $request->query('doc', 'bap'));
        $bapNumber->loadMissing([
            'auditDocument.audit.documents',
            'bap.audit.documents',
        ]);

        if ($docMode === 'lhp') {
            $audit = $bapNumber->auditDocument?->audit
                ?? $bapNumber->bap?->audit
                ?? (filled($bapNumber->formatted_bap_number)
                    ? Audit::with('documents')->where('audit_number', $bapNumber->formatted_bap_number)->first()
                    : null);
            $lhpDoc = $audit?->documents?->where('document_type', 'LHP')->sortByDesc('id')->first();

            if (!$lhpDoc && $audit && $request->user()) {
                $compiled = $lhpCompiler->compile($request->user(), [
                    'mode'               => 'audit',
                    'audit_id'           => $audit->id,
                    'store_id'           => null,
                    'start_date'         => null,
                    'end_date'           => null,
                    'category_id'        => null,
                    'status'             => null,
                    'business_entity_id' => null,
                    'should_compile'     => true,
                    'unscoped'           => true,
                ]);
                abort_if(!$compiled || !empty($compiled['empty']), 404, 'Lampiran LHP tidak tersedia.');

                $overrideEntityId = null;
                if (empty($compiled['meta']['entity']['id'])) {
                    $resolvedEntity = BusinessEntity::resolveForStore($bapNumber->resolvedBankEntity())->first();
                    $overrideEntityId = $resolvedEntity?->id;
                }

                return $lhpPdfExporter->export($compiled, [
                    'business_entity_id' => $overrideEntityId,
                ], true);
            }

            $path = $lhpDoc?->file_path;
            abort_if(empty($path), 404, 'Lampiran LHP tidak tersedia.');
            $downloadName = $lhpDoc->file_name ?: $lhpDoc->title ?: basename($path);
        } else {
            if ($bapNumber->bap_id && !$bapNumber->attachment_path) {
                return redirect()->route('bap.export-pdf', ['bap' => $bapNumber->bap_id, 'inline' => 1]);
            }

            $path = $bapNumber->attachment_path ?: $bapNumber->auditDocument?->file_path;
            abort_if(empty($path), 404, 'Lampiran BAP tidak tersedia.');
            $downloadName = $bapNumber->effectiveAttachmentLabel() ?: basename($path);
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return redirect()->away($path);
        }

        $defaultDisk = config('filesystems.default', 'local');

        if ($defaultDisk === 's3') {
            try {
                if (Storage::disk('s3')->exists($path)) {
                    $url = Storage::disk('s3')->temporaryUrl($path, now()->addMinutes(30), [
                        'ResponseContentDisposition' => 'inline; filename="' . addslashes($downloadName) . '"',
                    ]);
                    return redirect()->away($url);
                }
            } catch (\Throwable) {
                try {
                    return redirect()->away(Storage::disk('s3')->url($path));
                } catch (\Throwable) {
                }
            }
        }

        foreach (['public', 'local'] as $disk) {
            try {
                if (Storage::disk($disk)->exists($path)) {
                    $fullPath = Storage::disk($disk)->path($path);
                    return response()->file($fullPath, [
                        'Content-Disposition' => 'inline; filename="' . addslashes($downloadName) . '"',
                    ]);
                }
            } catch (\Throwable) {
            }
        }

        abort(404, 'File BAP tidak ditemukan di storage.');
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
            'bank_burden_entity'   => ['nullable', 'string', 'max:150'],
            'salary_burden_entity' => ['nullable', 'string', 'max:150'],
            'bap_number'           => ['nullable', 'integer', 'min:1', 'max:999999'],
            'formatted_bap_number' => ['nullable', 'string', 'max:150'],
            'pic'                  => ['required', 'string', 'max:150'],
            'store_code'           => ['nullable', 'string', 'max:255'],
            'location_name'        => ['nullable', 'string', 'max:200'],
            'purpose'              => ['required', 'string', 'max:255'],
            'so_result_types'      => ['nullable', 'array'],
            'so_result_types.*'    => ['string', 'max:80'],
            'nominal'              => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'period_label'         => ['nullable', 'string', 'max:50'],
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
            'bank_burden_entity'      => filled($validated['bank_burden_entity'] ?? null) ? trim((string) $validated['bank_burden_entity']) : null,
            'salary_burden_entity'    => filled($validated['salary_burden_entity'] ?? null) ? trim((string) $validated['salary_burden_entity']) : null,
            'bap_number'              => $bapNumber,
            'formatted_bap_number'    => $formattedNumber,
            'pic'                     => trim((string) $validated['pic']),
            'store_code'              => filled($validated['store_code'] ?? null) ? strtoupper(trim((string) $validated['store_code'])) : null,
            'location_name'           => filled($validated['location_name'] ?? null) ? trim((string) $validated['location_name']) : null,
            'purpose'                 => trim((string) $validated['purpose']),
            'so_result_types'         => $soTypes,
            'nominal'                 => isset($validated['nominal']) && $validated['nominal'] !== '' ? (float) $validated['nominal'] : 0,
            'period_label'            => filled($validated['period_label'] ?? null) ? strtoupper(trim((string) $validated['period_label'])) : null,
            'status'                  => $validated['status'],
        ];
    }
}
