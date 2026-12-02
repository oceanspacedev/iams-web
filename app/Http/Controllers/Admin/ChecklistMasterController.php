<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChecklistItem;
use App\Models\ChecklistSection;
use App\Models\ChecklistTemplate;
use App\Models\StoreType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChecklistMasterController extends Controller
{
    public function index(Request $request): Response
    {
        $templates = ChecklistTemplate::query()
            ->with(['sections.items'])
            ->withCount('checklists')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (ChecklistTemplate $tpl) {
                $sections = $tpl->sections->values()->map(function (ChecklistSection $sec, int $sIdx) {
                    return [
                        'id'         => $sec->id,
                        'title'      => $sec->title,
                        'sort_order' => $sec->sort_order,
                        'is_active'  => (bool) $sec->is_active,
                        'letter'     => chr(65 + ($sIdx % 26)),
                        'items'      => $sec->items->values()->map(fn (ChecklistItem $item) => [
                            'id'         => $item->id,
                            'label'      => $item->label,
                            'sort_order' => $item->sort_order,
                            'is_active'  => (bool) $item->is_active,
                        ])->all(),
                    ];
                })->all();

                $totalItems = collect($sections)->sum(fn ($s) => count($s['items']));

                return [
                    'id'               => $tpl->id,
                    'name'             => $tpl->name,
                    'slug'             => $tpl->slug,
                    'description'      => $tpl->description,
                    'store_type_code'  => $tpl->store_type_code,
                    'is_active'        => (bool) $tpl->is_active,
                    'sort_order'       => $tpl->sort_order,
                    'checklists_count' => (int) $tpl->checklists_count,
                    'sections_count'   => count($sections),
                    'items_count'      => $totalItems,
                    'sections'         => $sections,
                ];
            })
            ->values();

        return Inertia::render('Admin/ChecklistMasters/Index', [
            'templates'         => $templates,
            'storeTypes'        => StoreType::activeOptions(),
            'initialTemplateId' => $request->filled('template_id') ? (int) $request->query('template_id') : null,
        ]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:150'],
            'description'     => ['nullable', 'string', 'max:255'],
            'store_type_code' => ['nullable', 'string', 'max:60'],
        ]);

        $name = trim($validated['name']);
        $maxOrder = (int) ChecklistTemplate::max('sort_order');

        $template = ChecklistTemplate::create([
            'name'            => $name,
            'slug'            => ChecklistTemplate::uniqueSlug($name),
            'description'     => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
            'store_type_code' => filled($validated['store_type_code'] ?? null) ? trim((string) $validated['store_type_code']) : null,
            'is_active'       => true,
            'sort_order'      => $maxOrder + 1,
        ]);

        return redirect()
            ->route('admin.checklist-masters.index', ['template_id' => $template->id])
            ->with('success', "Template \"{$template->name}\" berhasil ditambahkan.");
    }

    public function updateTemplate(Request $request, ChecklistTemplate $template): RedirectResponse
    {
        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:150'],
            'description'     => ['nullable', 'string', 'max:255'],
            'store_type_code' => ['nullable', 'string', 'max:60'],
        ]);

        $name = trim($validated['name']);
        $template->update([
            'name'            => $name,
            'slug'            => ChecklistTemplate::uniqueSlug($name, $template->id),
            'description'     => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
            'store_type_code' => filled($validated['store_type_code'] ?? null) ? trim((string) $validated['store_type_code']) : null,
        ]);

        return redirect()->back()->with('success', 'Template ceklis berhasil diperbarui.');
    }

    public function toggleTemplate(ChecklistTemplate $template): RedirectResponse
    {
        $template->update(['is_active' => !$template->is_active]);

        return redirect()->back()->with(
            'success',
            $template->is_active ? 'Template ceklis diaktifkan.' : 'Template ceklis dinonaktifkan.'
        );
    }

    public function destroyTemplate(ChecklistTemplate $template): RedirectResponse
    {
        $name = $template->name;
        $template->delete();

        return redirect()
            ->route('admin.checklist-masters.index')
            ->with('success', "Template \"{$name}\" berhasil dihapus.");
    }

    public function storeSection(Request $request, ChecklistTemplate $template): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
        ]);

        $maxOrder = (int) $template->sections()->max('sort_order');

        $template->sections()->create([
            'title'      => trim($validated['title']),
            'sort_order' => $maxOrder + 1,
            'is_active'  => true,
        ]);

        return redirect()->back()->with('success', 'Bagian (section) baru berhasil ditambahkan.');
    }

    public function updateSection(Request $request, ChecklistSection $section): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
        ]);

        $section->update([
            'title' => trim($validated['title']),
        ]);

        return redirect()->back()->with('success', 'Nama bagian berhasil diperbarui.');
    }

    public function moveSection(Request $request, ChecklistSection $section): RedirectResponse
    {
        $direction = $request->input('direction') === 'down' ? 'down' : 'up';
        $siblings = ChecklistSection::where('checklist_template_id', $section->checklist_template_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->values();

        $this->swapOrder($siblings, $section->id, $direction);

        return redirect()->back();
    }

    public function destroySection(ChecklistSection $section): RedirectResponse
    {
        $section->delete();

        return redirect()->back()->with('success', 'Bagian dan seluruh item di dalamnya berhasil dihapus.');
    }

    public function storeItem(Request $request, ChecklistSection $section): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:500'],
        ]);

        $maxOrder = (int) $section->items()->max('sort_order');

        $section->items()->create([
            'label'      => trim($validated['label']),
            'sort_order' => $maxOrder + 1,
            'is_active'  => true,
        ]);

        return redirect()->back()->with('success', 'Item pemeriksaan berhasil ditambahkan.');
    }

    public function updateItem(Request $request, ChecklistItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:500'],
        ]);

        $item->update([
            'label' => trim($validated['label']),
        ]);

        return redirect()->back()->with('success', 'Item pemeriksaan berhasil diperbarui.');
    }

    public function moveItem(Request $request, ChecklistItem $item): RedirectResponse
    {
        $direction = $request->input('direction') === 'down' ? 'down' : 'up';
        $siblings = ChecklistItem::where('checklist_section_id', $item->checklist_section_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->values();

        $this->swapOrder($siblings, $item->id, $direction);

        return redirect()->back();
    }

    public function destroyItem(ChecklistItem $item): RedirectResponse
    {
        $item->delete();

        return redirect()->back()->with('success', 'Item pemeriksaan berhasil dihapus.');
    }

    /**
     * Normalize sequential sort_order and swap the target model with its neighbor.
     *
     * @param  \Illuminate\Support\Collection<int, \Illuminate\Database\Eloquent\Model>  $siblings
     */
    private function swapOrder($siblings, int $targetId, string $direction): void
    {
        $idx = $siblings->search(fn ($m) => (int) $m->id === $targetId);
        if ($idx === false) {
            return;
        }

        $swapIdx = $direction === 'up' ? $idx - 1 : $idx + 1;
        if ($swapIdx < 0 || $swapIdx >= $siblings->count()) {
            return;
        }

        $ordered = $siblings->all();
        [$ordered[$idx], $ordered[$swapIdx]] = [$ordered[$swapIdx], $ordered[$idx]];

        foreach ($ordered as $pos => $model) {
            $newOrder = $pos + 1;
            if ((int) $model->sort_order !== $newOrder) {
                $model->update(['sort_order' => $newOrder]);
            }
        }
    }
}
