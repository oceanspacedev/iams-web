<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditCategory;
use App\Models\Store;
use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->query('status', 'all');

        $query = User::with(['roles', 'stores', 'auditCategory', 'auditCategories'])->orderByDesc('created_at');

        if ($status === 'pending') {
            $query->where('approval_status', 'pending');
        } elseif ($status === 'active') {
            $query->where('approval_status', 'approved')->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where(function ($q) {
                $q->where('approval_status', 'rejected')
                  ->orWhere(function ($sub) {
                      $sub->where('approval_status', 'approved')->where('is_active', false);
                  });
            });
        }

        $users = $query->get()->map(function ($u) {
            $categoryIds = $u->auditCategories->pluck('id')->map(fn ($id) => (int) $id)->values()->toArray();
            if (empty($categoryIds) && $u->audit_category_id) {
                $categoryIds = [(int) $u->audit_category_id];
            }
            $categoryLabel = $u->auditCategories->pluck('name')->join(', ') ?: $u->auditCategory?->name;

            return [
                'id'                 => $u->id,
                'name'               => $u->name,
                'email'              => $u->email,
                'phone'              => $u->phone ?: '—',
                'role'               => $u->roles->first()?->name ?? '-',
                'is_active'          => (bool) $u->is_active,
                'approval_status'    => $u->approval_status ?? 'approved',
                'requested_role'     => $u->requested_role,
                'audit_category_id'  => $categoryIds[0] ?? null,
                'audit_category_ids' => $categoryIds,
                'audit_category'     => $categoryLabel,
                'rejection_reason'   => $u->rejection_reason,
                'stores'             => $u->stores->pluck('name')->join(', ') ?: '—',
                'created_at'         => $u->created_at?->format('d M Y H:i'),
            ];
        });

        $stats = [
            'all'      => User::count(),
            'active'   => User::where('approval_status', 'approved')->where('is_active', true)->count(),
            'pending'  => User::where('approval_status', 'pending')->count(),
            'inactive' => User::where('approval_status', 'rejected')
                            ->orWhere(function ($sub) {
                                $sub->where('approval_status', 'approved')->where('is_active', false);
                            })->count(),
        ];

        return Inertia::render('Admin/Users/Index', [
            'users'           => $users,
            'currentStatus'   => $status,
            'stats'           => $stats,
            'roles'           => Role::pluck('name'),
            'auditCategories' => AuditCategory::active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Users/Create', [
            'auditCategories' => AuditCategory::active()->orderBy('name')->get(['id', 'name']),
            'roles'           => Role::where('name', '!=', 'auditee')->pluck('name'),
            'stores'          => Store::active()->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'              => 'required|string|max:255',
            'email'             => 'required|email|unique:users,email|max:255',
            'phone'             => 'nullable|string|max:20',
            'password'          => 'required|string|min:6',
            'audit_category_id'   => 'nullable|integer|exists:audit_categories,id',
            'audit_category_ids'  => 'nullable|array',
            'audit_category_ids.*' => 'integer|exists:audit_categories,id',
            'role'                => 'required|in:admin,chief,asmen,coordinator,auditor',
            'is_active'           => 'boolean',
            'stores'              => 'nullable|array',
            'stores.*'            => 'exists:stores,id',
        ]);

        $user = User::create([
            'name'              => $validated['name'],
            'email'             => $validated['email'],
            'phone'             => $validated['phone'] ?? null,
            'password'          => Hash::make($validated['password']),
            'is_active'         => $validated['is_active'] ?? true,
            'approval_status'   => 'approved',
        ]);

        $user->assignRole($validated['role']);
        $user->syncAuditCategories(
            in_array($validated['role'], ['auditor', 'coordinator'], true)
                ? $this->extractCategoryIds($validated)
                : []
        );

        if (!empty($validated['stores'])) {
            $user->stores()->sync($validated['stores']);
        }

        return redirect()->route('admin.users.index')->with('success', 'Data saved! User berhasil dibuat.');
    }

    public function edit(User $user): Response
    {
        $user->load(['roles', 'stores', 'auditCategories']);
        $categoryIds = $user->auditCategories->pluck('id')->map(fn ($id) => (int) $id)->values()->toArray();
        if (empty($categoryIds) && $user->audit_category_id) {
            $categoryIds = [(int) $user->audit_category_id];
        }

        return Inertia::render('Admin/Users/Edit', [
            'user' => [
                'id'                 => $user->id,
                'name'               => $user->name,
                'email'              => $user->email,
                'phone'              => $user->phone ?? '',
                'audit_category_id'  => $categoryIds[0] ?? null,
                'audit_category_ids' => $categoryIds,
                'role'               => $user->roles->first()?->name ?? 'auditor',
                'is_active'         => (bool) $user->is_active,
                'approval_status'   => $user->approval_status ?? 'approved',
                'stores'            => $user->stores->pluck('id')->toArray(),
            ],
            'auditCategories' => AuditCategory::active()->orderBy('name')->get(['id', 'name']),
            'roles'           => Role::where('name', '!=', 'auditee')->pluck('name'),
            'stores'          => Store::active()->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name'              => 'required|string|max:255',
            'email'             => 'required|email|max:255|unique:users,email,' . $user->id,
            'phone'             => 'nullable|string|max:20',
            'password'          => 'nullable|string|min:6',
            'audit_category_id'    => 'nullable|integer|exists:audit_categories,id',
            'audit_category_ids'   => 'nullable|array',
            'audit_category_ids.*' => 'integer|exists:audit_categories,id',
            'role'                 => 'required|in:admin,chief,asmen,coordinator,auditor',
            'is_active'            => 'boolean',
            'stores'               => 'nullable|array',
            'stores.*'             => 'exists:stores,id',
        ]);

        $user->update([
            'name'              => $validated['name'],
            'email'             => $validated['email'],
            'phone'             => $validated['phone'] ?? null,
            'is_active'         => $validated['is_active'] ?? true,
            'approval_status'   => 'approved',
            ...(!empty($validated['password']) ? ['password' => Hash::make($validated['password'])] : []),
        ]);

        $user->syncRoles([$validated['role']]);

        if (!in_array($validated['role'], ['auditor', 'coordinator'], true)) {
            $user->syncAuditCategories([]);
        } elseif (array_key_exists('audit_category_ids', $validated) || array_key_exists('audit_category_id', $validated)) {
            $user->syncAuditCategories($this->extractCategoryIds($validated));
        }

        if (isset($validated['stores'])) {
            $user->stores()->sync($validated['stores']);
        }

        return redirect()->route('admin.users.index')->with('success', 'Data saved! User berhasil diperbarui.');
    }

    public function updateAuditCategory(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'audit_category_id'    => 'nullable|integer|exists:audit_categories,id',
            'audit_category_ids'   => 'nullable|array',
            'audit_category_ids.*' => 'integer|exists:audit_categories,id',
        ]);

        if (!$user->hasCategoryScopedFindings()) {
            $user->syncAuditCategories([]);
            return back()->with('success', "Role '{$user->name}' otomatis memiliki akses penuh ke semua kategori.");
        }

        $categoryIds = $this->extractCategoryIds($validated);
        $user->syncAuditCategories($categoryIds);

        $categoryName = empty($categoryIds)
            ? 'Belum ditetapkan'
            : AuditCategory::whereIn('id', $categoryIds)->orderBy('name')->pluck('name')->join(', ');

        return back()->with('success', "Kategori audit untuk '{$user->name}' diperbarui: {$categoryName}.");
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role'                 => 'nullable|in:admin,chief,asmen,coordinator,auditor,auditee',
            'audit_category_id'    => 'nullable|integer|exists:audit_categories,id',
            'audit_category_ids'   => 'nullable|array',
            'audit_category_ids.*' => 'integer|exists:audit_categories,id',
        ]);

        $role = $validated['role'] ?? ($user->requested_role ?: 'auditor');

        $user->update([
            'approval_status'   => 'approved',
            'is_active'         => true,
            'rejection_reason'  => null,
        ]);

        $user->syncRoles([$role]);
        $user->syncAuditCategories(
            in_array($role, ['auditor', 'coordinator'], true)
                ? $this->extractCategoryIds($validated)
                : []
        );

        // Send WhatsApp notification
        WhatsAppService::notifyAccountApproved($user, ucfirst($role));

        return back()->with('success', "Akun '{$user->name}' berhasil DISETUJUI dengan jabatan " . ucfirst($role) . " dan notifikasi WhatsApp telah dikirimkan.");
    }

    private function extractCategoryIds(array $validated): array
    {
        if (array_key_exists('audit_category_ids', $validated)) {
            return collect($validated['audit_category_ids'] ?? [])
                ->filter(fn ($id) => $id !== null && $id !== '')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        return !empty($validated['audit_category_id'])
            ? [(int) $validated['audit_category_id']]
            : [];
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        $reason = $request->input('reason');

        $user->update([
            'approval_status'  => 'rejected',
            'is_active'        => false,
            'rejection_reason' => $reason,
        ]);

        // Send WhatsApp notification
        WhatsAppService::notifyAccountRejected($user, $reason);

        return back()->with('success', "Permohonan akun '{$user->name}' telah DITOLAK dan notifikasi WhatsApp telah dikirimkan.");
    }

    public function toggleActive(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
        }

        $user->update(['is_active' => !$user->is_active]);

        return back()->with('success', 'Status user berhasil diperbarui.');
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'User berhasil dihapus.');
    }
}
