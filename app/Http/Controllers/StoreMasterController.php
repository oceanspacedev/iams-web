<?php

namespace App\Http\Controllers;

use App\Models\BusinessEntity;
use App\Models\Store;
use App\Models\StoreType;
use App\Support\PublicAssetHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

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
}
