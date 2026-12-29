<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\AuditDocument;
use App\Models\Bap;
use App\Models\BapNumber;
use App\Models\BapRevisionNote;
use App\Models\BusinessEntity;
use App\Models\User;
use App\Notifications\BapRevisionNoteNotification;
use App\Services\BapCheckerRegistryService;
use App\Services\BapNumberExcelExportService;
use App\Services\LhpCompilerService;
use App\Services\LhpPdfExportService;
use App\Services\WhatsAppService;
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

        $oldFormatted = (string) ($bapNumber->formatted_bap_number ?? '');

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

        $this->syncLinkedBapNumber($bapNumber, $oldFormatted, $data['formatted_bap_number']);

        return redirect()->back()->with('success', 'Nomor BAP Audit berhasil diperbarui.');
    }

    /**
     * Quick-edit Nomor Urut, Format Penulisan BAP, dan/atau Badan Usaha (diizinkan untuk Admin dan Koordinator).
     */
    public function updateNumber(Request $request, BapNumber $bapNumber): RedirectResponse
    {
        $validated = $request->validate([
            'bap_number'           => ['nullable', 'integer', 'min:1', 'max:999999'],
            'formatted_bap_number' => ['required', 'string', 'max:150'],
            'business_entity'      => ['nullable', 'string', 'max:150'],
        ], [
            'formatted_bap_number.required' => 'Format penulisan nomor BAP wajib diisi.',
        ]);

        $oldFormatted = (string) ($bapNumber->formatted_bap_number ?? '');
        $newFormatted = trim((string) $validated['formatted_bap_number']);

        $newSeq = !empty($validated['bap_number'])
            ? (int) $validated['bap_number']
            : (preg_match('/^(\d+)/', $newFormatted, $m) ? (int) $m[1] : (int) $bapNumber->bap_number);

        $updates = [
            'bap_number'           => $newSeq,
            'formatted_bap_number' => $newFormatted,
        ];

        $entityChanged = false;
        $newEntity = trim((string) ($validated['business_entity'] ?? ''));
        if ($newEntity !== '') {
            $oldPrimary = trim((string) ($bapNumber->primary_business_entity ?? ''));
            $oldBank = trim((string) ($bapNumber->bank_burden_entity ?? ''));
            $oldSalary = trim((string) ($bapNumber->salary_burden_entity ?? ''));

            if ($newEntity !== $oldPrimary || $newEntity !== $oldBank) {
                $entityChanged = true;
            }

            $existingEntities = is_array($bapNumber->business_entities) ? $bapNumber->business_entities : [];
            $remainingEntities = array_values(array_filter(
                $existingEntities,
                fn ($e) => trim((string) $e) !== '' && trim((string) $e) !== $oldPrimary && trim((string) $e) !== $newEntity
            ));

            $updates['primary_business_entity'] = $newEntity;
            $updates['business_entities'] = array_values(array_merge([$newEntity], $remainingEntities));
            $updates['bank_burden_entity'] = $newEntity;

            // Update salary burden entity as well when it was unset, matched the old entity, or record is not finalized yet
            $salaryMatchesOld = $oldSalary === '' || $oldSalary === $oldBank || $oldSalary === $oldPrimary;
            if ($salaryMatchesOld || (!$bapNumber->is_checked && $bapNumber->status !== BapNumber::STATUS_SELESAI)) {
                $updates['salary_burden_entity'] = $newEntity;
            }
        }

        $bapNumber->update($updates);

        $this->syncLinkedBapNumber($bapNumber, $oldFormatted, $newFormatted);

        $message = $entityChanged
            ? "Nomor BAP ({$newFormatted}) dan Badan Usaha ({$newEntity}) berhasil diperbarui."
            : "Nomor BAP berhasil diperbarui menjadi {$newFormatted}.";

        return redirect()->back()->with('success', $message);
    }

    /**
     * Simpan PDF BAP hasil coret & paraf langsung dari editor PDF (Admin & Koordinator).
     */
    public function saveAnnotatedPdf(Request $request, BapNumber $bapNumber): RedirectResponse
    {
        $validated = $request->validate([
            'annotated_pdf'        => ['required', 'file', 'mimes:pdf', 'max:20480'],
            'note'                 => ['nullable', 'string', 'max:2000'],
            'bap_number'           => ['nullable', 'integer', 'min:1', 'max:999999'],
            'formatted_bap_number' => ['nullable', 'string', 'max:150'],
        ], [
            'annotated_pdf.required' => 'File PDF hasil coret & paraf tidak ditemukan.',
            'annotated_pdf.mimes'    => 'File hasil koreksi harus berupa PDF.',
            'annotated_pdf.max'      => 'Ukuran file PDF maksimal 20 MB.',
        ]);

        $file = $request->file('annotated_pdf');
        $newPath = PublicAssetHelper::storeFile($file, 'bap-attachments');

        $baseLabel = (string) ($bapNumber->effectiveAttachmentLabel() ?: $bapNumber->formatted_bap_number ?: ('BAP-' . $bapNumber->id));
        $baseLabel = preg_replace('/\.pdf$/i', '', $baseLabel) ?? $baseLabel;
        $baseLabel = preg_replace('/(_paraf)+$/i', '', $baseLabel) ?? $baseLabel;
        $baseLabel = trim(preg_replace('/[\/\\\\:*?"<>|]+/', '-', $baseLabel) ?? $baseLabel, ' -');
        if ($baseLabel === '') {
            $baseLabel = 'BAP-' . $bapNumber->id;
        }
        $newName = $baseLabel . '_paraf.pdf';

        $oldManualPath = $bapNumber->attachment_path;
        $auditDocPath = $bapNumber->auditDocument?->file_path;

        $oldFormatted = (string) ($bapNumber->formatted_bap_number ?? '');
        $newFormatted = trim((string) ($validated['formatted_bap_number'] ?? ''));

        $updates = [
            'attachment_path' => $newPath,
            'attachment_name' => $newName,
        ];

        $numberChanged = false;
        if ($newFormatted !== '' && $newFormatted !== $oldFormatted) {
            $newSeq = !empty($validated['bap_number'])
                ? (int) $validated['bap_number']
                : (preg_match('/^(\d+)/', $newFormatted, $m) ? (int) $m[1] : (int) $bapNumber->bap_number);
            $updates['bap_number'] = $newSeq;
            $updates['formatted_bap_number'] = $newFormatted;
            $numberChanged = true;
        }

        $bapNumber->update($updates);

        if ($oldManualPath && $oldManualPath !== $newPath && $oldManualPath !== $auditDocPath) {
            PublicAssetHelper::delete($oldManualPath);
        }

        if ($numberChanged) {
            $this->syncLinkedBapNumber($bapNumber, $oldFormatted, $newFormatted);
        }

        $actorName = $request->user()?->name ?: 'Admin';
        $customNote = trim((string) ($validated['note'] ?? ''));
        $logParts = ["PDF BAP dicoret & diparaf oleh {$actorName}."];
        if ($numberChanged) {
            $logParts[] = "Nomor BAP diperbarui: {$oldFormatted} -> {$newFormatted}.";
        }
        if ($customNote !== '') {
            $logParts[] = $customNote;
        }

        BapRevisionNote::create([
            'bap_number_id'   => $bapNumber->id,
            'coordinator_id'  => null,
            'created_by'      => $request->user()?->id,
            'note'            => implode(' ', $logParts),
            'attachment_path' => null,
            'attachment_name' => null,
            'wa_sent'         => false,
            'resolved_at'     => now(),
        ]);

        return redirect()->back()->with('success', 'PDF BAP dengan coretan & paraf berhasil disimpan.');
    }

    /**
     * Upload / ganti file BAP langsung dari daftar Nomor BAP Audit (khusus Admin).
     * Otomatis tersinkronisasi ke Dokumen Audit (My Audits) bila audit terkait ditemukan.
     */
    public function uploadBap(Request $request, BapNumber $bapNumber): RedirectResponse
    {
        $request->validate([
            'bap_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xlsx,xls', 'max:20480'],
        ], [
            'bap_file.required' => 'Pilih file BAP yang akan diunggah.',
            'bap_file.mimes'    => 'File BAP harus berupa PDF, gambar (JPG/PNG/WEBP), Word, atau Excel.',
            'bap_file.max'      => 'Ukuran file BAP maksimal 20 MB.',
        ]);

        $file = $request->file('bap_file');
        $newPath = PublicAssetHelper::storeFile($file, 'bap-attachments');
        $originalName = $file->getClientOriginalName() ?: ('BAP-' . $bapNumber->bap_number . '.' . $file->extension());
        $fileSize = (int) ($file->getSize() ?: 0);

        $bapNumber->loadMissing(['auditDocument.audit', 'bap.audit']);
        $oldManualPath = $bapNumber->attachment_path;
        $oldAuditDocPath = $bapNumber->auditDocument?->file_path;

        $linkedAudit = $bapNumber->auditDocument?->audit
            ?? $bapNumber->bap?->audit
            ?? (filled($bapNumber->formatted_bap_number)
                ? Audit::where('audit_number', trim((string) $bapNumber->formatted_bap_number))->first()
                : null);

        $auditDocId = $bapNumber->audit_document_id;

        if ($bapNumber->auditDocument) {
            $bapNumber->auditDocument->update([
                'file_path'   => $newPath,
                'file_name'   => $originalName,
                'file_size'   => $fileSize,
                'uploaded_by' => $request->user()?->id ?: $bapNumber->auditDocument->uploaded_by,
            ]);
            if ($oldAuditDocPath && $oldAuditDocPath !== $newPath) {
                PublicAssetHelper::delete($oldAuditDocPath);
            }
        } elseif ($linkedAudit) {
            $auditDoc = AuditDocument::create([
                'audit_id'      => $linkedAudit->id,
                'document_type' => 'BAP',
                'title'         => 'BAP ' . ($bapNumber->formatted_bap_number ?: $bapNumber->bap_number),
                'file_path'     => $newPath,
                'file_name'     => $originalName,
                'file_size'     => $fileSize,
                'receipt_proof' => $bapNumber->receipt_proof,
                'uploaded_by'   => $request->user()?->id,
            ]);
            $auditDocId = $auditDoc->id;
        }

        $bapNumber->update([
            'attachment_path'   => $newPath,
            'attachment_name'   => $originalName,
            'audit_document_id' => $auditDocId,
        ]);

        if ($oldManualPath && $oldManualPath !== $newPath && $oldManualPath !== $oldAuditDocPath) {
            PublicAssetHelper::delete($oldManualPath);
        }

        return redirect()->back()->with('success', "File BAP untuk {$bapNumber->formatted_bap_number} berhasil diunggah.");
    }

    private function syncLinkedBapNumber(BapNumber $bapNumber, string $oldFormatted, string $newFormatted): void
    {
        if ($newFormatted === '' || $oldFormatted === $newFormatted) {
            return;
        }

        if ($bapNumber->bap_id) {
            $bap = Bap::find($bapNumber->bap_id);
            if ($bap && $bap->number !== $newFormatted) {
                $bap->update(['number' => $newFormatted]);
            }
        }

        $bapNumber->loadMissing(['auditDocument.audit', 'bap.audit']);
        $linkedAudit = $bapNumber->auditDocument?->audit
            ?? $bapNumber->bap?->audit
            ?? ($oldFormatted !== '' ? Audit::where('audit_number', $oldFormatted)->first() : null);

        if ($linkedAudit && $linkedAudit->audit_number === $oldFormatted) {
            $collision = Audit::withTrashed()
                ->where('audit_number', $newFormatted)
                ->where('id', '!=', $linkedAudit->id)
                ->exists();
            if (!$collision) {
                $linkedAudit->update(['audit_number' => $newFormatted]);
            }
        }
    }

    /**
     * Tambah catatan perbaikan + opsional upload gambar/PDF & tag Koordinator (khusus Admin).
     */
    public function storeRevisionNote(Request $request, BapNumber $bapNumber): RedirectResponse
    {
        $validated = $request->validate([
            'coordinator_id' => ['nullable', 'integer', 'exists:users,id'],
            'note'           => ['required', 'string', 'max:2000'],
            'send_whatsapp'  => ['nullable', 'boolean'],
            'attachment'     => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:10240'],
        ], [
            'note.required'    => 'Tulis catatan perbaikan terlebih dahulu.',
            'attachment.mimes' => 'Lampiran harus berupa gambar (JPG, PNG, WEBP) atau PDF.',
            'attachment.max'   => 'Ukuran lampiran maksimal 10 MB.',
        ]);

        $attachmentPath = null;
        $attachmentName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentPath = PublicAssetHelper::storeFile($file, 'bap-revision-attachments');
            $attachmentName = $file->getClientOriginalName() ?: ('catatan-bap-' . now()->format('YmdHis') . '.' . $file->extension());
        }

        $coordinator = !empty($validated['coordinator_id'])
            ? User::find((int) $validated['coordinator_id'])
            : null;
        $sender = $request->user();
        $noteText = trim((string) $validated['note']);

        $revisionNote = BapRevisionNote::create([
            'bap_number_id'   => $bapNumber->id,
            'coordinator_id'  => $coordinator?->id,
            'created_by'      => $sender?->id,
            'note'            => $noteText,
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
            'wa_sent'         => false,
        ]);

        $notifiedIds = [];
        if ($coordinator) {
            try {
                $coordinator->notify(new BapRevisionNoteNotification($revisionNote));
                $notifiedIds[] = $coordinator->id;
            } catch (\Throwable) {
            }
        }

        // Also notify the audit's PIC/auditor in-app so staff sees the revision note & screenshot
        $bapNumber->loadMissing(['auditDocument.audit.auditor', 'bap.audit.auditor']);
        $auditorUser = $bapNumber->auditDocument?->audit?->auditor
            ?? $bapNumber->bap?->audit?->auditor
            ?? (filled($bapNumber->pic) ? User::where('is_active', true)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $bapNumber->pic))])->first() : null);
        if ($auditorUser && !in_array($auditorUser->id, $notifiedIds, true) && $auditorUser->id !== $sender?->id) {
            try {
                $auditorUser->notify(new BapRevisionNoteNotification($revisionNote));
            } catch (\Throwable) {
            }
        }

        $waMessage = '';
        if ($coordinator && $request->boolean('send_whatsapp', true)) {
            $res = WhatsAppService::sendBapRevisionTag(
                $coordinator,
                $bapNumber,
                $noteText,
                $sender?->name,
                filled($attachmentPath)
            );
            if ($res['sent']) {
                $revisionNote->update(['wa_sent' => true]);
                $waMessage = ' Notifikasi WA berhasil dikirim.';
            } else {
                $waMessage = ' (' . ($res['reason'] ?: 'WA tidak terkirim') . ')';
            }
        }

        $targetLabel = $coordinator ? " ke {$coordinator->name}" : '';

        return redirect()->back()->with('success', "Catatan perbaikan berhasil disimpan{$targetLabel}.{$waMessage}");
    }

    public function toggleRevisionNoteResolved(BapRevisionNote $revisionNote): RedirectResponse
    {
        $revisionNote->update([
            'resolved_at' => $revisionNote->resolved_at ? null : now(),
        ]);

        return redirect()->back()->with(
            'success',
            $revisionNote->resolved_at ? 'Catatan perbaikan ditandai selesai.' : 'Catatan perbaikan dibuka kembali.'
        );
    }

    public function destroyRevisionNote(BapRevisionNote $revisionNote): RedirectResponse
    {
        PublicAssetHelper::delete($revisionNote->attachment_path);
        $revisionNote->delete();

        return redirect()->back()->with('success', 'Catatan perbaikan berhasil dihapus.');
    }

    public function revisionNoteAttachment(BapRevisionNote $revisionNote): SymfonyResponse
    {
        $rawPath = (string) ($revisionNote->attachment_path ?? '');
        abort_if($rawPath === '', 404);

        if (str_starts_with($rawPath, 'http://') || str_starts_with($rawPath, 'https://')) {
            return redirect()->away($rawPath);
        }

        $fileName = $revisionNote->attachment_name ?: basename($rawPath);

        if (config('filesystems.default', 'local') === 's3') {
            try {
                if (Storage::disk('s3')->exists($rawPath)) {
                    $mime = Storage::disk('s3')->mimeType($rawPath) ?: 'application/octet-stream';
                    return response()->stream(function () use ($rawPath) {
                        $stream = Storage::disk('s3')->readStream($rawPath);
                        if (is_resource($stream)) {
                            fpassthru($stream);
                            fclose($stream);
                        }
                    }, 200, [
                        'Content-Type'        => $mime,
                        'Content-Disposition' => 'inline; filename="' . addslashes($fileName) . '"',
                    ]);
                }
            } catch (\Throwable) {
            }
        }

        foreach (['public', 'local'] as $disk) {
            if (Storage::disk($disk)->exists($rawPath)) {
                $fullPath = Storage::disk($disk)->path($rawPath);
                $mime = Storage::disk($disk)->mimeType($rawPath) ?: 'application/octet-stream';
                return response()->file($fullPath, [
                    'Content-Type'        => $mime,
                    'Content-Disposition' => 'inline; filename="' . addslashes($fileName) . '"',
                ]);
            }
        }

        abort(404);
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
        $forceStream = $request->boolean('stream');

        if ($defaultDisk === 's3') {
            try {
                if (Storage::disk('s3')->exists($path)) {
                    if ($forceStream) {
                        $mime = Storage::disk('s3')->mimeType($path) ?: 'application/pdf';
                        return response()->stream(function () use ($path) {
                            $stream = Storage::disk('s3')->readStream($path);
                            if (is_resource($stream)) {
                                fpassthru($stream);
                                fclose($stream);
                            }
                        }, 200, [
                            'Content-Type'        => $mime,
                            'Content-Disposition' => 'inline; filename="' . addslashes($downloadName) . '"',
                            'Cache-Control'       => 'no-store, max-age=0',
                        ]);
                    }

                    $url = Storage::disk('s3')->temporaryUrl($path, now()->addMinutes(30), [
                        'ResponseContentDisposition' => 'inline; filename="' . addslashes($downloadName) . '"',
                    ]);
                    return redirect()->away($url);
                }
            } catch (\Throwable) {
                if (!$forceStream) {
                    try {
                        return redirect()->away(Storage::disk('s3')->url($path));
                    } catch (\Throwable) {
                    }
                }
            }
        }

        foreach (['public', 'local'] as $disk) {
            try {
                if (Storage::disk($disk)->exists($path)) {
                    $fullPath = Storage::disk($disk)->path($path);
                    $headers = [
                        'Content-Disposition' => 'inline; filename="' . addslashes($downloadName) . '"',
                    ];
                    if ($forceStream) {
                        $headers['Cache-Control'] = 'no-store, max-age=0';
                    }
                    return response()->file($fullPath, $headers);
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
