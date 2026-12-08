<?php

namespace App\Http\Middleware;

use App\Models\Audit;
use App\Notifications\AuditClosureRequestedNotification;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id'    => $user->id,
                    'name'  => $user->name,
                    'email' => $user->email,
                    'roles' => $user->getRoleNames(),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error'   => fn () => $request->session()->get('error'),
                'message' => fn () => $request->session()->get('message'),
            ],
            'hidden_menus' => fn () => \App\Models\SystemSetting::hiddenMenus(),
            'notifications' => function () use ($user) {
                if (!$user) {
                    return [
                        'count'               => 0,
                        'db_unread_count'     => 0,
                        'pending_users_count' => 0,
                        'items'               => [],
                    ];
                }

                $items = collect();
                $dbUnreadCount = 0;

                if (\Illuminate\Support\Facades\Schema::hasTable('notifications')) {
                    $unread = $user->unreadNotifications()->where(function ($query) use ($user) {
                        $query->where('type', '!=', AuditClosureRequestedNotification::class)
                            ->orWhereIn('data->audit_id', Audit::select('audits.id')
                                ->whereHas('closureCoordinators', fn ($members) => $members->whereKey($user->id)));
                    });
                    $dbUnreadCount = (clone $unread)->count();
                    $dbItems = $unread
                        ->latest()
                        ->take(10)
                        ->get()
                        ->map(function ($n) {
                            $data = is_array($n->data) ? $n->data : [];

                            return [
                                'id'      => 'db-' . $n->id,
                                'db_id'   => $n->id,
                                'kind'    => $data['kind'] ?? 'general',
                                'title'   => $data['title'] ?? 'Notifikasi',
                                'message' => $data['message'] ?? '',
                                'time'    => $n->created_at ? $n->created_at->diffForHumans() : 'Baru saja',
                                'sort_ts' => $n->created_at?->timestamp ?? 0,
                                'url'     => $data['url'] ?? route('dashboard'),
                            ];
                        });
                    $items = $items->merge($dbItems);
                }

                $pendingUsersCount = 0;
                if ($user->hasAnyRole(['admin', 'chief'])) {
                    $pendingUsersCount = \App\Models\User::where('approval_status', 'pending')->count();
                    if ($pendingUsersCount > 0) {
                        $pendingUsers = \App\Models\User::where('approval_status', 'pending')
                            ->orderByDesc('created_at')
                            ->take(5)
                            ->get(['id', 'name', 'phone', 'requested_role', 'created_at'])
                            ->map(function ($u) {
                                $roleName = match ($u->requested_role) {
                                    'chief'       => 'Chief Auditor',
                                    'asmen'       => 'Asisten Manager',
                                    'coordinator' => 'Koordinator Audit',
                                    default       => 'Staff Audit',
                                };

                                return [
                                    'id'      => 'pending-' . $u->id,
                                    'db_id'   => null,
                                    'kind'    => 'user_pending',
                                    'title'   => 'Pendaftaran Akun Baru',
                                    'message' => "{$u->name} mengajukan jabatan {$roleName}",
                                    'time'    => $u->created_at ? $u->created_at->diffForHumans() : 'Baru saja',
                                    'sort_ts' => $u->created_at?->timestamp ?? 0,
                                    'url'     => route('admin.users.index', ['status' => 'pending']),
                                ];
                            });
                        $items = $items->merge($pendingUsers);
                    }
                }

                return [
                    'count'               => $dbUnreadCount + $pendingUsersCount,
                    'db_unread_count'     => $dbUnreadCount,
                    'pending_users_count' => $pendingUsersCount,
                    'items'               => $items->sortByDesc('sort_ts')->take(12)->values()->all(),
                ];
            },
        ];
    }
}
