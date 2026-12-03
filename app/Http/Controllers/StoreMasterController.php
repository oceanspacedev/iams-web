<?php

namespace App\Http\Controllers;

use App\Models\BusinessEntity;
use App\Models\Store;
use App\Models\StoreType;
use App\Support\PublicAssetHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class StoreMasterController extends Controller
{
    public function index(Request $request): Response
    {
        $stores = Store::query()->get(['business_entity', 'type']);

        $entityUsage = [];
        $typeUsage = [];

        foreach ($stores as $store) {
            $typeKey = strtolower(trim((string) ($store->type ?: 'toko')));
            $typeUsage[$typeKey] = ($typeUsage[$typeKey] ?? 0) + 1;

            if ($store->business_entity) {
                $parts = array_unique(array_filter(array_map('trim', explode(',', $store->business_entity))));
                foreach ($parts as $part) {
                    $key = strtolower(preg_replace('/\s+/', '', $part));
                    $entityUsage[$key] = ($entityUsage[$key] ?? 0) + 1;
                }
            }
        }

        $businessEntities = BusinessEntity::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(function (BusinessEntity $e) use ($entityUsage) {
                $key = BusinessEntity::compactKey($e->name);

                return [
                    'id'                      => $e->id,
                    'name'                    => $e->name,
                    'legal_name'              => $e->legal_name,
                    'letter_code'             => $e->letter_code,
                    'resolved_letter_code'    => $e->letterCode(),
                    'address'                 => $e->address,
                    'phone'                   => $e->phone,
                    'logo_url'                => $e->logoUrl(),
                    'has_complete_letterhead' => $e->hasCompleteLetterhead(),
                    'is_active'               => (bool) $e->is_active,
                    'sort_order'              => $e->sort_order,
                    'stores_count'            => $entityUsage[$key] ?? 0,
                ];
            });

        $storeTypes = StoreType::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(function ($t) use ($typeUsage) {
                return [
                    'id'           => $t->id,
                    'code'         => $t->code,
                    'name'         => $t->name,
                    'is_active'    => (bool) $t->is_active,
                    'sort_order'   => $t->sort_order,
                    'stores_count' => $typeUsage[strtolower($t->code)] ?? 0,
                ];
            });

        $routePrefix = $request->routeIs('admin.*') ? 'admin.' : 'coordinator.';

        return Inertia::render('Master/StoreReferences/Index', [
            'businessEntities' => $businessEntities,
            'storeTypes'       => $storeTypes,
            'routePrefix'      => $routePrefix,
        ]);
    }

    public function storeBusinessEntity(Request $request): RedirectResponse
    {
        $validated = $this->validateBusinessEntity($request);
        $maxOrder = (int) BusinessEntity::max('sort_order');

        $logoPath = $request->hasFile('logo')
            ? PublicAssetHelper::storeImage($request->file('logo'), 'business-entities/logos')
            : null;

        BusinessEntity::create([
            'name'        => $validated['name'],
            'legal_name'  => $validated['legal_name'] ?? null,
            'letter_code' => $validated['letter_code'] ?? null,
            'address'     => $validated['address'] ?? null,
            'phone'       => $validated['phone'] ?? null,
            'logo_path'   => $logoPath,
            'is_active'   => $validated['is_active'] ?? true,
            'sort_order'  => $maxOrder + 1,
        ]);

        return back()->with('success', "Badan usaha \"{$validated['name']}\" berhasil ditambahkan.");
    }

    public function updateBusinessEntity(Request $request, BusinessEntity $businessEntity): RedirectResponse
    {
        $validated = $this->validateBusinessEntity($request, $businessEntity->id);

        $oldName = $businessEntity->name;
        $newName = $validated['name'];
        $logoPath = $businessEntity->logo_path;

        if ($request->boolean('remove_logo') && !$request->hasFile('logo')) {
            PublicAssetHelper::delete($logoPath);
            $logoPath = null;
        }

        if ($request->hasFile('logo')) {
            PublicAssetHelper::delete($logoPath);
            $logoPath = PublicAssetHelper::storeImage($request->file('logo'), 'business-entities/logos');
        }

        $businessEntity->update([
            'name'        => $newName,
            'legal_name'  => $validated['legal_name'] ?? null,
            'letter_code' => $validated['letter_code'] ?? null,
            'address'     => $validated['address'] ?? null,
            'phone'       => $validated['phone'] ?? null,
            'logo_path'   => $logoPath,
            'is_active'   => $validated['is_active'] ?? $businessEntity->is_active,
        ]);

        // Sync renamed entity in existing stores so no store keeps a stale name
        if ($oldName !== $newName) {
            $oldCompact = BusinessEntity::compactKey($oldName);
            Store::query()
                ->whereNotNull('business_entity')
                ->get()
                ->each(function (Store $store) use ($oldCompact, $newName) {
                    $parts = array_filter(array_map('trim', explode(',', $store->business_entity)));
                    $changed = false;
                    $updated = [];
                    foreach ($parts as $part) {
                        if (BusinessEntity::compactKey($part) === $oldCompact) {
                            $updated[] = $newName;
                            $changed = true;
                        } else {
                            $updated[] = $part;
                        }
                    }
                    if ($changed) {
                        $store->update(['business_entity' => implode(', ', array_values(array_unique($updated)))]);
                    }
                });
        }

        return back()->with('success', "Badan usaha \"{$newName}\" berhasil diperbarui.");
    }

    private function validateBusinessEntity(Request $request, ?int $ignoreId = null): array
    {
        $request->merge([
            'name'        => trim((string) $request->input('name')),
            'legal_name'  => trim((string) $request->input('legal_name', '')) ?: null,
            'letter_code' => strtoupper(trim((string) $request->input('letter_code', ''))) ?: null,
            'address'     => trim((string) $request->input('address', '')) ?: null,
            'phone'       => trim((string) $request->input('phone', '')) ?: null,
        ]);

        $uniqueRule = 'unique:business_entities,name' . ($ignoreId ? ',' . $ignoreId : '');

        return $request->validate([
            'name'        => ['required', 'string', 'max:150', $uniqueRule],
            'legal_name'  => ['nullable', 'string', 'max:200'],
            'letter_code' => ['nullable', 'string', 'max:20'],
            'address'     => ['nullable', 'string', 'max:255'],
            'phone'       => ['nullable', 'string', 'max:100'],
            'logo'        => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'is_active'   => ['boolean'],
        ], [
            'name.required' => 'Nama badan usaha wajib diisi.',
            'name.unique'   => 'Badan usaha tersebut sudah terdaftar.',
            'logo.image'    => 'File logo harus berupa gambar (PNG/JPG/WEBP).',
            'logo.max'      => 'Ukuran logo maksimal 2 MB.',
        ]);
    }

    public function toggleBusinessEntity(BusinessEntity $businessEntity): RedirectResponse
    {
        $businessEntity->update([
            'is_active' => !$businessEntity->is_active,
        ]);

        $label = $businessEntity->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Badan usaha \"{$businessEntity->name}\" berhasil {$label}.");
    }

    public function destroyBusinessEntity(BusinessEntity $businessEntity): RedirectResponse
    {
        $compact = strtolower(preg_replace('/\s+/', '', $businessEntity->name));
        $usedCount = Store::query()
            ->whereNotNull('business_entity')
            ->get(['business_entity'])
            ->filter(function (Store $store) use ($compact) {
                $parts = array_filter(array_map('trim', explode(',', $store->business_entity)));
                foreach ($parts as $part) {
                    if (strtolower(preg_replace('/\s+/', '', $part)) === $compact) {
                        return true;
                    }
                }
                return false;
            })
            ->count();

        if ($usedCount > 0) {
            return back()->with('error', "Badan usaha \"{$businessEntity->name}\" masih digunakan oleh {$usedCount} unit toko/gudang. Nonaktifkan saja jika tidak ingin ditampilkan di pilihan.");
        }

        $name = $businessEntity->name;
        PublicAssetHelper::delete($businessEntity->logo_path);
        $businessEntity->delete();

        return back()->with('success', "Badan usaha \"{$name}\" berhasil dihapus.");
    }

    public function storeType(Request $request): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $validated = $request->validate([
            'name'      => 'required|string|max:100|unique:store_types,name',
            'is_active' => 'boolean',
        ], [
            'name.required' => 'Nama tipe unit wajib diisi.',
            'name.unique'   => 'Tipe unit tersebut sudah terdaftar.',
        ]);

        $baseCode = Str::slug($validated['name'], '_');
        if ($baseCode === '') {
            $baseCode = 'tipe_' . time();
        }
        $baseCode = substr($baseCode, 0, 45);

        $code = $baseCode;
        $suffix = 2;
        while (StoreType::where('code', $code)->exists()) {
            $code = substr($baseCode, 0, 42) . '_' . $suffix++;
        }

        $maxOrder = (int) StoreType::max('sort_order');

        StoreType::create([
            'code'       => $code,
            'name'       => $validated['name'],
            'is_active'  => $validated['is_active'] ?? true,
            'sort_order' => $maxOrder + 1,
        ]);

        return back()->with('success', "Tipe unit \"{$validated['name']}\" berhasil ditambahkan.");
    }

    public function updateType(Request $request, StoreType $storeType): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $validated = $request->validate([
            'name'      => 'required|string|max:100|unique:store_types,name,' . $storeType->id,
            'is_active' => 'boolean',
        ], [
            'name.required' => 'Nama tipe unit wajib diisi.',
            'name.unique'   => 'Tipe unit tersebut sudah terdaftar.',
        ]);

        $storeType->update([
            'name'      => $validated['name'],
            'is_active' => $validated['is_active'] ?? $storeType->is_active,
        ]);

        return back()->with('success', "Tipe unit \"{$validated['name']}\" berhasil diperbarui.");
    }

    public function toggleType(StoreType $storeType): RedirectResponse
    {
        $storeType->update([
            'is_active' => !$storeType->is_active,
        ]);

        $label = $storeType->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Tipe unit \"{$storeType->name}\" berhasil {$label}.");
    }

    public function destroyType(StoreType $storeType): RedirectResponse
    {
        $usedCount = Store::query()
            ->whereRaw('LOWER(type) = ?', [strtolower($storeType->code)])
            ->count();

        if ($usedCount > 0) {
            return back()->with('error', "Tipe unit \"{$storeType->name}\" masih digunakan oleh {$usedCount} unit toko/gudang. Nonaktifkan saja jika tidak ingin ditampilkan di pilihan.");
        }

        $name = $storeType->name;
        $storeType->delete();

        return back()->with('success', "Tipe unit \"{$name}\" berhasil dihapus.");
    }

    public function downloadBusinessEntityTemplate(): BinaryFileResponse
    {
        $xlsxPath = $this->createBusinessEntityWorkbook(includeExisting: true);

        return response()
            ->download($xlsxPath, 'Template_Badan_Usaha_Kop_Surat.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    public function exportBusinessEntityPack(): BinaryFileResponse
    {
        $xlsxPath = $this->createBusinessEntityWorkbook(includeExisting: true);
        $tempZip = tempnam(sys_get_temp_dir(), 'iams_be_pack_');
        $zipPath = $tempZip . '.zip';
        @unlink($tempZip);

        $zip = new ZipArchive();
        abort_if($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true, 500, 'Gagal membuat paket ZIP.');

        $zip->addFile($xlsxPath, 'Data_Badan_Usaha.xlsx');

        BusinessEntity::orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->each(function (BusinessEntity $entity) use ($zip) {
                if ($entity->logo_path) {
                    $bytes = PublicAssetHelper::readBytes($entity->logo_path);
                    if ($bytes !== null) {
                        $zip->addFromString('logos/' . basename($entity->logo_path), $bytes);
                    }
                }
            });

        $zip->close();
        @unlink($xlsxPath);

        return response()
            ->download($zipPath, 'Paket_Badan_Usaha_Kop_Surat.zip', [
                'Content-Type' => 'application/zip',
            ])
            ->deleteFileAfterSend(true);
    }

    public function importBusinessEntities(Request $request): RedirectResponse
    {
        $request->validate([
            'file'      => ['required', 'file', 'mimes:xlsx,xls,csv,txt,zip', 'max:20480'],
            'logo_zip'  => ['nullable', 'file', 'mimes:zip', 'max:20480'],
            'logos'     => ['nullable', 'array'],
            'logos.*'   => ['file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ], [
            'file.required' => 'File data (.xlsx/.csv/.zip) wajib dipilih.',
            'file.mimes'    => 'Format file utama harus Excel (.xlsx/.xls), CSV, atau Paket (.zip).',
            'logo_zip.mimes'=> 'File kumpulan logo harus berformat .zip.',
            'logos.*.image' => 'Semua file di kumpulan logo harus berupa gambar PNG/JPG/WEBP.',
        ]);

        $uploadedImages = [];
        $tempFilesToCleanup = [];
        $spreadsheetPath = null;

        try {
            $mainFile = $request->file('file');
            $mainExt = strtolower($mainFile->getClientOriginalExtension());

            if ($mainExt === 'zip') {
                $extracted = $this->extractImagesAndSheetFromZip($mainFile->getRealPath(), $uploadedImages);
                if (!$extracted['spreadsheet']) {
                    return back()->with('error', 'File .zip harus berisi file Excel (.xlsx/.csv) data Badan Usaha.');
                }
                $spreadsheetPath = $extracted['spreadsheet'];
                $tempFilesToCleanup = array_merge($tempFilesToCleanup, $extracted['temps']);
            } else {
                $spreadsheetPath = $mainFile->getRealPath();
            }

            if ($request->hasFile('logo_zip')) {
                $this->extractImagesAndSheetFromZip($request->file('logo_zip')->getRealPath(), $uploadedImages);
            }

            if ($request->hasFile('logos')) {
                foreach ($request->file('logos') as $imgFile) {
                    $origName = basename((string) $imgFile->getClientOriginalName());
                    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                        continue;
                    }
                    $bytes = file_get_contents($imgFile->getRealPath());
                    if ($bytes !== false) {
                        $this->registerImageLookup($uploadedImages, $origName, $ext, $bytes);
                    }
                }
            }

            $spreadsheet = IOFactory::load($spreadsheetPath);
            $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
            if (count($rows) < 2) {
                return back()->with('error', 'File tidak memiliki baris data Badan Usaha.');
            }

            $rawHeader = array_shift($rows);
            $headers = array_map(
                fn ($h) => strtolower(trim((string) preg_replace('/[^a-z0-9_]+/i', '_', trim((string) $h)), '_')),
                $rawHeader
            );

            $existingByCompact = BusinessEntity::all()->keyBy(fn (BusinessEntity $e) => BusinessEntity::compactKey($e->name));
            $maxOrder = (int) BusinessEntity::max('sort_order');

            $inserted = 0;
            $updated = 0;
            $logosAttached = 0;

            foreach ($rows as $row) {
                $mapped = [];
                foreach ($headers as $idx => $key) {
                    if ($key !== '') {
                        $mapped[$key] = trim((string) ($row[$idx] ?? ''));
                    }
                }

                $name = $mapped['nama_badan_usaha'] ?? $mapped['name'] ?? $mapped['nama'] ?? $mapped['badan_usaha'] ?? '';
                if ($name === '') {
                    continue;
                }

                $legalName = $mapped['nama_kop_resmi'] ?? $mapped['legal_name'] ?? $mapped['nama_resmi'] ?? null;
                $letterCode = strtoupper(trim((string) ($mapped['kode_surat'] ?? $mapped['letter_code'] ?? $mapped['kode'] ?? '')));
                $address = $mapped['alamat'] ?? $mapped['address'] ?? null;
                $phone = $mapped['telepon'] ?? $mapped['no_telepon'] ?? $mapped['no_telp'] ?? $mapped['phone'] ?? null;
                $logoCol = $mapped['nama_file_logo'] ?? $mapped['logo_file'] ?? $mapped['logo_path'] ?? $mapped['logo'] ?? '';
                $activeRaw = strtolower(trim((string) ($mapped['aktif'] ?? $mapped['is_active'] ?? $mapped['status'] ?? 'ya')));
                $isActive = !in_array($activeRaw, ['0', 'tidak', 'no', 'false', 'nonaktif', 'inactive'], true);

                $compact = BusinessEntity::compactKey($name);
                /** @var BusinessEntity|null $existing */
                $existing = $existingByCompact->get($compact);

                // Resolve logo image
                $newLogoPath = $existing?->logo_path;
                $matchedImg = $this->findMatchingImage($uploadedImages, $logoCol, $letterCode, $name);
                if ($matchedImg !== null) {
                    $slug = Str::slug($letterCode !== '' ? $letterCode : $name) ?: ('entity_' . time());
                    $fileName = "{$slug}.{$matchedImg['ext']}";
                    $storagePath = "business-entities/logos/{$fileName}";
                    PublicAssetHelper::putBytes($storagePath, $matchedImg['bytes']);

                    if ($existing?->logo_path && str_starts_with($existing->logo_path, 'business-entities/logos/') && $existing->logo_path !== $storagePath) {
                        PublicAssetHelper::delete($existing->logo_path);
                    }

                    $newLogoPath = $storagePath;
                    $logosAttached++;
                } elseif ($logoCol !== '') {
                    $safeBase = basename($logoCol);
                    if (is_file(public_path("images/letterheads/{$safeBase}"))) {
                        $newLogoPath = "images/letterheads/{$safeBase}";
                        $logosAttached++;
                    } elseif (is_file(public_path(ltrim($logoCol, '/')))) {
                        $newLogoPath = ltrim($logoCol, '/');
                        $logosAttached++;
                    }
                }

                $payload = [
                    'name'        => $name,
                    'legal_name'  => ($legalName !== '' ? $legalName : ($existing?->legal_name)),
                    'letter_code' => ($letterCode !== '' ? $letterCode : ($existing?->letter_code)),
                    'address'     => ($address !== '' ? $address : ($existing?->address)),
                    'phone'       => ($phone !== '' ? $phone : ($existing?->phone)),
                    'logo_path'   => $newLogoPath,
                    'is_active'   => $isActive,
                ];

                if ($existing) {
                    $existing->update($payload);
                    $updated++;
                } else {
                    $maxOrder++;
                    $payload['sort_order'] = $maxOrder;
                    $created = BusinessEntity::create($payload);
                    $existingByCompact->put($compact, $created);
                    $inserted++;
                }
            }

            return back()->with('success', "Import Badan Usaha selesai: {$inserted} ditambah, {$updated} diperbarui, {$logosAttached} logo terpasang.");
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memproses file import: ' . $e->getMessage());
        } finally {
            foreach ($tempFilesToCleanup as $tmp) {
                @unlink($tmp);
            }
        }
    }

    private function createBusinessEntityWorkbook(bool $includeExisting = true): string
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Badan Usaha');

        $headers = [
            'nama_badan_usaha',
            'nama_kop_resmi',
            'kode_surat',
            'alamat',
            'telepon',
            'nama_file_logo',
            'aktif',
        ];

        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:G1')->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 10, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1E3A8A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $rowNum = 2;
        if ($includeExisting) {
            $entities = BusinessEntity::orderBy('sort_order')->orderBy('id')->get();
            foreach ($entities as $entity) {
                $sheet->fromArray([
                    $entity->name,
                    $entity->legal_name ?? '',
                    $entity->letter_code ?? '',
                    $entity->address ?? '',
                    $entity->phone ?? '',
                    $entity->logo_path ? basename($entity->logo_path) : '',
                    $entity->is_active ? 'Ya' : 'Tidak',
                ], null, "A{$rowNum}");
                $rowNum++;
            }
        }

        if ($rowNum === 2) {
            $sheet->fromArray([
                'CV. CONTOH BADAN USAHA',
                'CV. CONTOH BADAN USAHA',
                'CBU',
                'Jl. Contoh Alamat No. 10, Cirebon',
                '0231-8332833',
                'cbu.png',
                'Ya',
            ], null, 'A2');
            $rowNum = 3;
        }

        $lastRow = $rowNum - 1;
        $sheet->getStyle("A1:G{$lastRow}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFD1D5DB']]],
        ]);

        foreach (['A' => 34, 'B' => 36, 'C' => 14, 'D' => 56, 'E' => 22, 'F' => 22, 'G' => 10] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        // Panduan sheet
        $guide = $spreadsheet->createSheet();
        $guide->setTitle('Panduan');
        $guide->fromArray([
            ['Panduan Import Massal Badan Usaha & Kop Surat'],
            ['1. Isi daftar Badan Usaha pada sheet "Data Badan Usaha" tanpa mengubah nama header baris 1.'],
            ['2. Kolom "nama_file_logo" diisi nama file gambar (mis. cs.png). Jika kosong, sistem otomatis mencocokkan kode_surat (mis. CS -> cs.png).'],
            ['3. Siapkan seluruh file gambar logo (.png/.jpg/.webp) ke dalam 1 file .zip, atau pilih semua file gambar langsung saat import.'],
            ['4. Anda juga bisa langsung upload 1 file Paket (.zip) hasil "Export Paket (.zip)" untuk memindahkan seluruh master & logo ke server lain.'],
        ], null, 'A1');
        $guide->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $guide->getColumnDimension('A')->setWidth(110);

        $spreadsheet->setActiveSheetIndex(0);

        $temp = tempnam(sys_get_temp_dir(), 'iams_be_tpl_');
        $xlsxPath = $temp . '.xlsx';
        @unlink($temp);

        (new Xlsx($spreadsheet))->save($xlsxPath);

        return $xlsxPath;
    }

    /**
     * @return array{spreadsheet: ?string, temps: array<int, string>}
     */
    private function extractImagesAndSheetFromZip(string $zipPath, array &$images): array
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['spreadsheet' => null, 'temps' => []];
        }

        $spreadsheetPath = null;
        $temps = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if (str_ends_with($entryName, '/') || str_contains($entryName, '__MACOSX')) {
                continue;
            }

            $base = basename($entryName);
            if ($base === '' || str_starts_with($base, '.')) {
                continue;
            }

            $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
            $bytes = $zip->getFromIndex($i);
            if ($bytes === false) {
                continue;
            }

            if ($spreadsheetPath === null && in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
                $tmp = tempnam(sys_get_temp_dir(), 'iams_be_imp_');
                $target = $tmp . '.' . $ext;
                @unlink($tmp);
                file_put_contents($target, $bytes);
                $spreadsheetPath = $target;
                $temps[] = $target;
                continue;
            }

            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && strlen($bytes) <= 2 * 1024 * 1024) {
                if (@getimagesizefromstring($bytes) !== false) {
                    $this->registerImageLookup($images, $base, $ext, $bytes);
                }
            }
        }

        $zip->close();

        return ['spreadsheet' => $spreadsheetPath, 'temps' => $temps];
    }

    private function registerImageLookup(array &$images, string $basename, string $ext, string $bytes): void
    {
        $payload = ['ext' => $ext === 'jpeg' ? 'jpg' : $ext, 'bytes' => $bytes, 'basename' => $basename];
        $lowerBase = strtolower($basename);
        $stem = strtolower(pathinfo($basename, PATHINFO_FILENAME));

        $images[$lowerBase] = $payload;
        if (!isset($images[$stem])) {
            $images[$stem] = $payload;
        }
    }

    private function findMatchingImage(array $images, string $logoCol, string $letterCode, string $entityName): ?array
    {
        $candidates = array_filter([
            strtolower(basename($logoCol)),
            strtolower(pathinfo(basename($logoCol), PATHINFO_FILENAME)),
            strtolower($letterCode),
            strtolower(preg_replace('/[^a-z0-9]+/i', '', $entityName)),
        ]);

        foreach ($candidates as $key) {
            if (isset($images[$key])) {
                return $images[$key];
            }
        }

        return null;
    }
}
