<?php

namespace App\Http\Controllers;

use App\Models\BusinessEntity;
use App\Models\Store;
use App\Models\StoreType;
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
            ->map(function ($e) use ($entityUsage) {
                $key = strtolower(preg_replace('/\s+/', '', $e->name));
                return [
                    'id'           => $e->id,
                    'name'         => $e->name,
                    'is_active'    => (bool) $e->is_active,
                    'sort_order'   => $e->sort_order,
                    'stores_count' => $entityUsage[$key] ?? 0,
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
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $validated = $request->validate([
            'name'      => 'required|string|max:150|unique:business_entities,name',
            'is_active' => 'boolean',
        ], [
            'name.required' => 'Nama badan usaha wajib diisi.',
            'name.unique'   => 'Badan usaha tersebut sudah terdaftar.',
        ]);

        $maxOrder = (int) BusinessEntity::max('sort_order');

        BusinessEntity::create([
            'name'       => $validated['name'],
            'is_active'  => $validated['is_active'] ?? true,
            'sort_order' => $maxOrder + 1,
        ]);

        return back()->with('success', "Badan usaha \"{$validated['name']}\" berhasil ditambahkan.");
    }

    public function updateBusinessEntity(Request $request, BusinessEntity $businessEntity): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $validated = $request->validate([
            'name'      => 'required|string|max:150|unique:business_entities,name,' . $businessEntity->id,
            'is_active' => 'boolean',
        ], [
            'name.required' => 'Nama badan usaha wajib diisi.',
            'name.unique'   => 'Badan usaha tersebut sudah terdaftar.',
        ]);

        $oldName = $businessEntity->name;
        $newName = $validated['name'];

        $businessEntity->update([
            'name'      => $newName,
            'is_active' => $validated['is_active'] ?? $businessEntity->is_active,
        ]);

        // Sync renamed entity in existing stores so no store keeps a stale name
        if ($oldName !== $newName) {
            $oldCompact = strtolower(preg_replace('/\s+/', '', $oldName));
            Store::query()
                ->whereNotNull('business_entity')
                ->get()
                ->each(function (Store $store) use ($oldCompact, $newName) {
                    $parts = array_filter(array_map('trim', explode(',', $store->business_entity)));
                    $changed = false;
                    $updated = [];
                    foreach ($parts as $part) {
                        if (strtolower(preg_replace('/\s+/', '', $part)) === $oldCompact) {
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
