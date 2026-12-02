<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\AuditType;
use App\Models\Finding;
use App\Models\FindingTopic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AuditMasterController extends Controller
{
    public function index(Request $request): Response
    {
        $categories = AuditCategory::query()
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        $auditUsage = Audit::query()
            ->whereNotNull('audit_type')
            ->selectRaw('category_id, LOWER(TRIM(audit_type)) as type_key, COUNT(*) as total')
            ->groupBy('category_id', 'type_key')
            ->get()
            ->mapWithKeys(fn ($r) => ["{$r->category_id}|{$r->type_key}" => (int) $r->total])
            ->all();

        $findingUsage = Finding::query()
            ->whereNotNull('finding_topic')
            ->selectRaw('category_id, LOWER(TRIM(finding_topic)) as topic_key, COUNT(*) as total')
            ->groupBy('category_id', 'topic_key')
            ->get()
            ->mapWithKeys(fn ($r) => ["{$r->category_id}|{$r->topic_key}" => (int) $r->total])
            ->all();

        $auditTypes = AuditType::query()
            ->with('category:id,name,is_active')
            ->orderBy('audit_category_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (AuditType $t) use ($auditUsage) {
                $key = $t->audit_category_id . '|' . strtolower(trim($t->name));
                return [
                    'id'                => $t->id,
                    'audit_category_id' => $t->audit_category_id,
                    'category_name'     => $t->category?->name ?? '—',
                    'name'              => $t->name,
                    'is_active'         => (bool) $t->is_active,
                    'sort_order'        => $t->sort_order,
                    'usage_count'       => $auditUsage[$key] ?? 0,
                ];
            });

        $findingTopics = FindingTopic::query()
            ->with('category:id,name,is_active')
            ->orderBy('audit_category_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (FindingTopic $topic) use ($findingUsage) {
                $key = $topic->audit_category_id . '|' . strtolower(trim($topic->name));
                return [
                    'id'                => $topic->id,
                    'audit_category_id' => $topic->audit_category_id,
                    'category_name'     => $topic->category?->name ?? '—',
                    'name'              => $topic->name,
                    'is_active'         => (bool) $topic->is_active,
                    'sort_order'        => $topic->sort_order,
                    'usage_count'       => $findingUsage[$key] ?? 0,
                ];
            });

        return Inertia::render('Admin/AuditMasters/Index', [
            'categories'    => $categories->map(fn ($c) => [
                'id'        => $c->id,
                'name'      => $c->name,
                'is_active' => (bool) $c->is_active,
            ]),
            'auditTypes'        => $auditTypes,
            'findingTopics'     => $findingTopics,
            'initialTab'        => $request->query('tab') === 'topics' ? 'topics' : 'types',
            'initialCategoryId' => $request->filled('category_id') ? (string) $request->query('category_id') : 'all',
        ]);
    }

    public function storeAuditType(Request $request): RedirectResponse
    {
        return $this->storeMasterItem($request, $this->typeMeta());
    }

    public function updateAuditType(Request $request, AuditType $auditType): RedirectResponse
    {
        return $this->updateMasterItem($request, $auditType, $this->typeMeta());
    }

    public function toggleAuditType(AuditType $auditType): RedirectResponse
    {
        return $this->toggleMasterItem($auditType, $this->typeMeta());
    }

    public function destroyAuditType(AuditType $auditType): RedirectResponse
    {
        return $this->destroyMasterItem($auditType, $this->typeMeta());
    }

    public function storeFindingTopic(Request $request): RedirectResponse
    {
        return $this->storeMasterItem($request, $this->topicMeta());
    }

    public function updateFindingTopic(Request $request, FindingTopic $findingTopic): RedirectResponse
    {
        return $this->updateMasterItem($request, $findingTopic, $this->topicMeta());
    }

    public function toggleFindingTopic(FindingTopic $findingTopic): RedirectResponse
    {
        return $this->toggleMasterItem($findingTopic, $this->topicMeta());
    }

    public function moveFindingTopic(Request $request, FindingTopic $findingTopic): RedirectResponse
    {
        $direction = $request->input('direction') === 'up' ? 'up' : 'down';

        $siblings = FindingTopic::query()
            ->where('audit_category_id', $findingTopic->audit_category_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->values();

        foreach ($siblings as $i => $row) {
            if ($row->sort_order !== $i + 1) {
                $row->update(['sort_order' => $i + 1]);
            }
        }

        $currentIndex = $siblings->search(fn ($row) => $row->id === $findingTopic->id);
        if ($currentIndex !== false) {
            $targetIndex = $direction === 'up' ? $currentIndex - 1 : $currentIndex + 1;
            if ($targetIndex >= 0 && $targetIndex < $siblings->count()) {
                $current = $siblings[$currentIndex];
                $neighbor = $siblings[$targetIndex];
                $tempOrder = $current->sort_order;
                $current->update(['sort_order' => $neighbor->sort_order]);
                $neighbor->update(['sort_order' => $tempOrder]);
            }
        }

        AuditCategory::find($findingTopic->audit_category_id)?->syncMasterJson();

        return back()->with('success', 'Urutan kelompok temuan diperbarui.');
    }

    public function destroyFindingTopic(FindingTopic $findingTopic): RedirectResponse
    {
        return $this->destroyMasterItem($findingTopic, $this->topicMeta());
    }

    private function typeMeta(): array
    {
        return [
            'model'       => AuditType::class,
            'table'       => 'audit_types',
            'max'         => 100,
            'label'       => 'Jenis audit',
            'usageModel'  => Audit::class,
            'usageColumn' => 'audit_type',
            'usageLabel'  => 'surat tugas audit',
        ];
    }

    private function topicMeta(): array
    {
        return [
            'model'       => FindingTopic::class,
            'table'       => 'finding_topics',
            'max'         => 150,
            'label'       => 'Kelompok temuan',
            'usageModel'  => Finding::class,
            'usageColumn' => 'finding_topic',
            'usageLabel'  => 'temuan audit',
        ];
    }

    private function storeMasterItem(Request $request, array $meta): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $catId = (int) $request->input('audit_category_id');

        $validated = $request->validate([
            'audit_category_id' => ['required', 'exists:audit_categories,id'],
            'name'              => [
                'required',
                'string',
                'max:' . $meta['max'],
                Rule::unique($meta['table'], 'name')->where('audit_category_id', $catId),
            ],
            'is_active'         => ['boolean'],
        ], [
            'audit_category_id.required' => 'Divisi / Kategori Audit wajib dipilih.',
            'name.required'              => "{$meta['label']} wajib diisi.",
            'name.unique'                => "{$meta['label']} tersebut sudah ada di kategori ini.",
        ]);

        /** @var class-string<Model> $modelClass */
        $modelClass = $meta['model'];
        $maxOrder = (int) $modelClass::where('audit_category_id', $validated['audit_category_id'])->max('sort_order');

        $modelClass::create([
            'audit_category_id' => $validated['audit_category_id'],
            'name'              => $validated['name'],
            'is_active'         => $validated['is_active'] ?? true,
            'sort_order'        => $maxOrder + 1,
        ]);

        AuditCategory::find($validated['audit_category_id'])?->syncMasterJson();

        return back()->with('success', "{$meta['label']} \"{$validated['name']}\" berhasil ditambahkan.");
    }

    private function updateMasterItem(Request $request, Model $item, array $meta): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $catId = (int) $request->input('audit_category_id');

        $validated = $request->validate([
            'audit_category_id' => ['required', 'exists:audit_categories,id'],
            'name'              => [
                'required',
                'string',
                'max:' . $meta['max'],
                Rule::unique($meta['table'], 'name')
                    ->where('audit_category_id', $catId)
                    ->ignore($item->getKey()),
            ],
            'is_active'         => ['boolean'],
        ], [
            'audit_category_id.required' => 'Divisi / Kategori Audit wajib dipilih.',
            'name.required'              => "{$meta['label']} wajib diisi.",
            'name.unique'                => "{$meta['label']} tersebut sudah ada di kategori ini.",
        ]);

        $oldCatId = (int) $item->audit_category_id;
        $oldName = (string) $item->name;
        $newCatId = (int) $validated['audit_category_id'];
        $newName = $validated['name'];

        $item->update([
            'audit_category_id' => $newCatId,
            'name'              => $newName,
            'is_active'         => $validated['is_active'] ?? $item->is_active,
        ]);

        if ($oldCatId === $newCatId && $oldName !== $newName) {
            /** @var class-string<Model> $usageModel */
            $usageModel = $meta['usageModel'];
            $usageModel::query()
                ->where('category_id', $oldCatId)
                ->whereRaw("LOWER(TRIM({$meta['usageColumn']})) = ?", [strtolower(trim($oldName))])
                ->update([$meta['usageColumn'] => $newName]);
        }

        if ($oldCatId !== $newCatId) {
            AuditCategory::find($oldCatId)?->syncMasterJson();
        }
        AuditCategory::find($newCatId)?->syncMasterJson();

        return back()->with('success', "{$meta['label']} \"{$newName}\" berhasil diperbarui.");
    }

    private function toggleMasterItem(Model $item, array $meta): RedirectResponse
    {
        $item->update(['is_active' => !$item->is_active]);
        AuditCategory::find($item->audit_category_id)?->syncMasterJson();

        $state = $item->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "{$meta['label']} \"{$item->name}\" berhasil {$state}.");
    }

    private function destroyMasterItem(Model $item, array $meta): RedirectResponse
    {
        /** @var class-string<Model> $usageModel */
        $usageModel = $meta['usageModel'];
        $usedCount = $usageModel::query()
            ->where('category_id', $item->audit_category_id)
            ->whereRaw("LOWER(TRIM({$meta['usageColumn']})) = ?", [strtolower(trim((string) $item->name))])
            ->count();

        if ($usedCount > 0) {
            return back()->with('error', "{$meta['label']} \"{$item->name}\" masih digunakan pada {$usedCount} {$meta['usageLabel']}. Nonaktifkan saja jika tidak ingin tampil di dropdown.");
        }

        $catId = $item->audit_category_id;
        $name = $item->name;
        $item->delete();

        AuditCategory::find($catId)?->syncMasterJson();

        return back()->with('success', "{$meta['label']} \"{$name}\" berhasil dihapus.");
    }
}
