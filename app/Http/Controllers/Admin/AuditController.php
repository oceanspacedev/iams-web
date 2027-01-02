<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\AuditCategory;
use App\Models\AuditNotification;
use App\Models\Finding;
use App\Models\Sop;
use App\Models\Store;
use App\Models\User;
use App\Services\AuditNotificationService;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Audit::with(['store', 'auditor', 'category'])
            ->withCount('findings')
            ->orderBy('audit_date', 'desc');

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->query('category_id'));
        }

        if ($request->filled('audit_type')) {
            $query->where('audit_type', $request->query('audit_type'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('audit_date', '>=', $request->query('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('audit_date', '<=', $request->query('date_to'));
        }

        if ($request->filled('month') && is_numeric($request->query('month'))) {
            $query->whereMonth('audit_date', (int) $request->query('month'));
        }

        if ($request->filled('year') && is_numeric($request->query('year'))) {
            $query->whereYear('audit_date', (int) $request->query('year'));
        }

        $findingsFilter = (string) $request->query('findings_filter', '');
        if ($findingsFilter === 'with_findings') {
            $query->has('findings');
        } elseif ($findingsFilter === 'without_findings') {
            $query->doesntHave('findings');
        }

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('audit_number', 'like', "%{$search}%")
                  ->orWhere('title', 'like', "%{$search}%")
                  ->orWhere('audit_type', 'like', "%{$search}%")
                  ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('auditor', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            });
        }

        $audits = $query->get()
            ->map(fn ($audit) => [
                'id'             => $audit->id,
                'audit_number'   => $audit->audit_number,
                'title'          => $audit->title,
                'category'       => $audit->category?->name ?? '—',
                'category_id'    => $audit->category_id,
                'audit_type'     => $audit->audit_type,
                'store'          => $audit->store?->name ?? '—',
                'store_code'     => $audit->store?->code ?? '—',
                'auditor'        => $audit->auditor?->name ?? '—',
                'audit_date'     => $audit->audit_date->format('d M Y'),
                'audit_date_raw' => $audit->audit_date->format('Y-m-d'),
                'audit_time'     => $audit->audit_time ?: '09:00',
                'status'         => $audit->status,
                'findings_count' => $audit->findings_count,
            ]);

        return Inertia::render('Admin/Audits/Index', [
            'audits'     => $audits,
            'categories' => AuditCategory::active()->orderBy('name')->get(['id', 'name', 'audit_types']),
            'filters'    => [
                'category_id'     => $request->query('category_id', ''),
                'audit_type'      => $request->query('audit_type', ''),
                'date_from'       => $request->query('date_from', ''),
                'date_to'         => $request->query('date_to', ''),
                'month'           => $request->query('month', ''),
                'year'            => $request->query('year', ''),
                'findings_filter' => $findingsFilter,
                'search'          => $request->query('search', ''),
            ],
        ]);
    }

    public function create(): Response
    {
        $upcomingAudits = Audit::with(['store:id,name,code', 'category:id,name', 'auditor:id,name', 'auditors:id,name'])
            ->whereIn('status', ['PLANNED', 'IN_PROGRESS'])
            ->orderBy('audit_date', 'asc')
            ->orderBy('audit_time', 'asc')
            ->limit(6)
            ->get()
            ->map(fn ($a) => [
                'id'                   => $a->id,
                'audit_number'         => $a->audit_number,
                'title'                => $a->title,
                'store_id'             => $a->store_id,
                'store_name'           => $a->store?->name ?? '—',
                'store_code'           => $a->store?->code ?? '',
                'category'             => $a->category?->name ?? '—',
                'audit_date'           => $a->audit_date?->format('Y-m-d'),
                'audit_date_formatted' => $a->audit_date?->format('d M Y'),
                'audit_time'           => $a->audit_time ?: '09:00',
                'status'               => $a->status,
                'lead_auditor'         => $a->auditor?->name ?? '—',
                'auditors_count'       => $a->auditors->count(),
            ]);

        return Inertia::render('Admin/Audits/Create', [
            'stores'          => Store::active()->orderBy('name')->get(['id', 'name', 'code', 'business_entity', 'type', 'address', 'area']),
            'categories'      => AuditCategory::active()->orderBy('name')->get(['id', 'name', 'audit_types', 'finding_topics']),
            'auditors'        => User::whereHas('roles', fn ($q) => $q->whereIn('name', ['auditor', 'coordinator']))
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'suggested_number' => Audit::generateNumber(),
            'upcoming_audits'  => $upcomingAudits,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'audit_number'       => 'required|string|max:50|unique:audits,audit_number',
            'title'              => 'nullable|string|max:255',
            'category_id'        => 'nullable|exists:audit_categories,id',
            'audit_type'         => 'nullable|string|max:100',
            'store_id'           => 'nullable|exists:stores,id',
            'custom_store_name'  => 'nullable|string|max:255',
            'auditor_ids'        => 'nullable|array|max:5',
            'auditor_ids.*'      => 'exists:users,id',
            'audit_date'         => 'required|date',
            'audit_time'         => 'nullable|string',
            'location'           => 'nullable|string|max:255',
            'status'             => 'required|in:PLANNED,IN_PROGRESS,COMPLETED,CLOSED',
            'notes'              => 'nullable|string',
        ]);

        if (!empty($validated['custom_store_name'])) {
            $storeName = trim($validated['custom_store_name']);
            $cleanCodeSlug = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $storeName), 0, 4)) ?: 'STR';
            $store = Store::firstOrCreate(
                ['name' => $storeName],
                [
                    'code'            => 'CSA-' . $cleanCodeSlug . '-' . rand(100, 999),
                    'business_entity' => 'CSA Retail / Unit',
                    'type'            => 'toko',
                    'status'          => 'active',
                ]
            );
            $storeId = $store->id;
        } elseif (!empty($validated['store_id'])) {
            $storeId = $validated['store_id'];
        } else {
            return back()->withErrors(['store_id' => 'Silakan pilih toko yang ada atau ketik nama toko / badan usaha baru.'])->withInput();
        }

        $auditorIds = array_values(array_unique(array_map('intval', array_filter($validated['auditor_ids'] ?? []))));
        $leadAuditorId = $auditorIds[0] ?? null;

        $audit = Audit::create([
            'audit_number' => $validated['audit_number'],
            'title'        => $validated['title'] ?? null,
            'category_id'  => $validated['category_id'] ?? null,
            'audit_type'   => filled($validated['audit_type'] ?? null) ? trim($validated['audit_type']) : null,
            'store_id'     => $storeId,
            'auditor_id'   => $leadAuditorId,
            'audit_date'   => $validated['audit_date'],
            'audit_time'   => $validated['audit_time'] ?? '09:00',
            'location'     => $validated['location'] ?? null,
            'status'       => $validated['status'],
            'notes'        => $validated['notes'] ?? null,
        ]);

        $audit->auditors()->syncWithPivotValues($auditorIds, ['is_scheduled' => true]);

        // Auto calculate notification schedules based on rules (H-7, H-3, H-1, Hari H)
        $audit->syncNotificationSchedules();

        WhatsAppService::notifyAuditScheduled($audit);
        \App\Notifications\AuditScheduledNotification::dispatchForAudit($audit, $request->user());

        $msg = count($auditorIds) > 0
            ? 'Data saved! Audit berhasil dibuat dengan ' . count($auditorIds) . ' auditor.'
            : 'Data saved! Audit berhasil dibuat (auditor akan terisi otomatis saat ada pembaruan/unggah).';

        return redirect()->route('admin.audits.show', $audit)->with('success', $msg);
    }

    public function show(Audit $audit): Response
    {
        $audit->load([
            'category',
            'store',
            'auditor',
            'auditors',
            'documents.uploader',
            'notifications.rule',
            'findings.category',
            'findings.sop',
            'findings.severityReviewer',
            'findings.actionPlan',
        ]);

        // If no notifications scheduled yet, sync now
        if ($audit->notifications->isEmpty() && $audit->status === 'PLANNED') {
            $audit->syncNotificationSchedules();
            $audit->load('notifications.rule');
        }

        return Inertia::render('Admin/Audits/Show', [
            'audit' => [
                'id'           => $audit->id,
                'audit_number' => $audit->audit_number,
                'title'        => $audit->title,
                'category'     => $audit->category?->name,
                'category_id'  => $audit->category_id,
                'audit_type'   => $audit->audit_type,
                'store'        => $audit->store?->only(['name', 'code', 'business_entity', 'type', 'area', 'regional']) ?? ['name' => '—', 'code' => '—'],
                'auditor'      => $audit->auditor?->only(['name', 'email', 'phone']) ?? ['name' => '—', 'email' => '', 'phone' => ''],
                'auditors'     => $audit->auditors->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email]),
                'audit_date'   => $audit->audit_date?->format('d M Y') ?? '—',
                'audit_time'   => $audit->audit_time ?: '09:00',
                'location'     => $audit->location ?: ($audit->store ? "{$audit->store->name} ({$audit->store->code})" : '-'),
                'status'       => $audit->status,
                'notes'        => $audit->notes,
                'documents'    => $audit->documents->map(fn ($d) => [
                    'id'            => $d->id,
                    'document_type' => $d->document_type,
                    'title'         => $d->title,
                    'file_name'     => $d->file_name,
                    'file_size'     => $d->file_size,
                    'file_url'      => $d->file_url,
                    'notes'         => $d->notes,
                    'receipt_proof' => $d->receipt_proof,
                    'uploaded_by'   => $d->uploader?->name ?? 'System',
                    'created_at'    => $d->created_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB',
                ]),
                'notifications' => $audit->notifications->sortBy('scheduled_at')->values()->map(fn ($n) => [
                    'id'           => $n->id,
                    'rule_name'    => $n->rule?->name ?? 'Notifikasi',
                    'days_before'  => $n->rule?->days_before ?? 0,
                    'scheduled_at' => $n->scheduled_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB',
                    'sent_at'      => $n->sent_at?->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ($n->sent_at ? ' WIB' : ''),
                    'channel'      => $n->channel,
                    'recipient'    => $n->recipient,
                    'status'       => $n->status,
                    'error_message'=> $n->error_message,
                ]),
                'findings'     => $audit->findings->map(fn ($f) => [
                    'id'             => $f->id,
                    'category'       => $f->category?->name ?? '—',
                    'finding_topic'  => $f->finding_topic,
                    'sop'            => $f->sop?->only(['code', 'title']),
                    'finding'        => $f->finding,
                    'loss_amount'    => $f->loss_amount,
                    'surplus_amount' => $f->surplus_amount,
                    'severity'       => $f->severity,
                    'status'         => $f->status,
                    'recommendation' => $f->recommendation,
                    'action_plan'    => $f->actionPlan,
                ]),
            ],
            'categories' => AuditCategory::orderBy('name')->get(['id', 'name', 'audit_types', 'finding_topics']),
            'sops'       => Sop::active()->orderBy('code')->get(['id', 'code', 'title']),
        ]);
    }

    public function edit(Audit $audit): Response
    {
        $audit->load('store');
        $selectedAuditorIds = $audit->auditors()
            ->where(fn ($q) => $q->where('audit_auditor.is_scheduled', true)->orWhereNull('audit_auditor.is_scheduled'))
            ->orderByRaw('CASE WHEN users.id = ? THEN 0 ELSE 1 END', [$audit->auditor_id])
            ->orderBy('users.id')->pluck('users.id')->all();

        $stores = Store::active()->orderBy('name')->get(['id', 'name', 'code', 'business_entity', 'type', 'address', 'area']);
        if ($audit->store_id && !$stores->contains('id', $audit->store_id) && $audit->store) {
            $stores->prepend($audit->store);
        }

        $auditors = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['auditor', 'coordinator']))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $missingAuditorIds = array_diff($selectedAuditorIds, $auditors->pluck('id')->toArray());
        if (!empty($missingAuditorIds)) {
            $extraAuditors = User::whereIn('id', $missingAuditorIds)->get(['id', 'name', 'email']);
            $auditors = $auditors->concat($extraAuditors);
        }

        return Inertia::render('Admin/Audits/Edit', [
            'audit' => [
                'id'           => $audit->id,
                'audit_number' => $audit->audit_number,
                'title'        => $audit->title,
                'category_id'  => $audit->category_id,
                'audit_type'   => $audit->audit_type,
                'store_id'     => $audit->store_id,
                'auditor_id'   => $audit->auditor_id,
                'auditor_ids'  => $selectedAuditorIds,
                'audit_date'   => $audit->audit_date->format('Y-m-d'),
                'audit_time'   => $audit->audit_time ?: '09:00',
                'location'     => $audit->location,
                'status'       => $audit->status,
                'notes'        => $audit->notes,
            ],
            'categories' => AuditCategory::active()->orderBy('name')->get(['id', 'name', 'audit_types', 'finding_topics']),
            'stores'     => $stores,
            'auditors'   => $auditors,
        ]);
    }

    public function update(Request $request, Audit $audit): RedirectResponse
    {
        $validated = $request->validate([
            'audit_number'       => 'required|string|max:50|unique:audits,audit_number,' . $audit->id,
            'title'              => 'nullable|string|max:255',
            'category_id'        => 'nullable|exists:audit_categories,id',
            'audit_type'         => 'nullable|string|max:100',
            'store_id'           => 'nullable|exists:stores,id',
            'custom_store_name'  => 'nullable|string|max:255',
            'auditor_ids'        => 'nullable|array|max:5',
            'auditor_ids.*'      => 'exists:users,id',
            'audit_date'         => 'required|date',
            'audit_time'         => 'nullable|string',
            'location'           => 'nullable|string|max:255',
            'status'             => 'required|in:PLANNED,IN_PROGRESS,COMPLETED,CLOSED',
            'notes'              => 'nullable|string',
        ]);

        if (!empty($validated['custom_store_name'])) {
            $storeName = trim($validated['custom_store_name']);
            $cleanCodeSlug = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $storeName), 0, 4)) ?: 'STR';
            $store = Store::firstOrCreate(
                ['name' => $storeName],
                [
                    'code'            => 'CSA-' . $cleanCodeSlug . '-' . rand(100, 999),
                    'business_entity' => 'CSA Retail / Unit',
                    'type'            => 'toko',
                    'status'          => 'active',
                ]
            );
            $storeId = $store->id;
        } elseif (!empty($validated['store_id'])) {
            $storeId = $validated['store_id'];
        } else {
            $storeId = $audit->store_id;
        }

        $auditorIds = array_values(array_unique(array_map('intval', array_filter($validated['auditor_ids'] ?? []))));
        $leadAuditorId = $auditorIds[0] ?? $request->user()?->id;

        DB::transaction(function () use ($audit, $validated, $storeId, $leadAuditorId, $auditorIds) {
            $audit = Audit::lockForUpdate()->findOrFail($audit->id);
            $audit->update([
                'audit_number' => $validated['audit_number'],
                'title'        => $validated['title'] ?? null,
                'category_id'  => $validated['category_id'] ?? null,
                'audit_type'   => filled($validated['audit_type'] ?? null) ? trim($validated['audit_type']) : null,
                'store_id'     => $storeId,
                'auditor_id'   => $leadAuditorId,
                'audit_date'   => $validated['audit_date'],
                'audit_time'   => $validated['audit_time'] ?? '09:00',
                'location'     => $validated['location'] ?? null,
                'status'       => $validated['status'],
                'notes'        => $validated['notes'] ?? null,
            ]);

            $team = array_fill_keys($auditorIds, ['is_scheduled' => true]);
            if (!$team && $leadAuditorId) {
                $team[$leadAuditorId] = ['is_scheduled' => false];
            }
            $audit->auditors()->sync($team);
            $audit->syncNotificationSchedules();
        });

        return redirect()->route('admin.audits.show', $audit)->with('success', 'Data saved! Audit berhasil diperbarui & jadwal notifikasi disinkronkan.');
    }

    public function destroy(Audit $audit): RedirectResponse
    {
        $audit->delete();

        return redirect()->route('admin.audits.index')->with('success', 'Audit berhasil dihapus.');
    }

    public function sendNotificationNow(AuditNotification $notification): RedirectResponse
    {
        $ok = AuditNotificationService::dispatch($notification);

        return back()->with($ok ? 'success' : 'error', $ok ? 'Notifikasi WhatsApp berhasil dikirim.' : ($notification->error_message ?: 'Gagal mengirim notifikasi.'));
    }

    public function storeFinding(Request $request, Audit $audit): RedirectResponse
    {
        $validated = $request->validate([
            'category_id'     => 'required|exists:audit_categories,id',
            'finding_topic'   => 'nullable|string|max:150',
            'sop_id'          => 'nullable|exists:sops,id',
            'finding'         => 'required|string',
            'loss_amount'     => 'nullable|numeric|min:0',
            'surplus_amount'  => 'nullable|numeric|min:0',
            'auditor_opinion' => 'nullable|string',
            'recommendation'  => 'required|string',
            'severity'        => Finding::VALIDATION_RULE_SEVERITY,
            'status'          => 'required|in:OPEN,IN_PROGRESS,WAITING_VERIFICATION,VERIFIED,CLOSED',
        ]);

        $validated['finding_topic'] = filled($validated['finding_topic'] ?? null)
            ? trim($validated['finding_topic'])
            : null;

        $finding = $audit->findings()->create($validated);
        $finding->actionPlan()->create(['status' => 'OPEN']);
        $finding->followUp()->create([]);
        $audit->recordActingAuditor($request->user());

        try {
            WhatsAppService::notifyFindingCreated($finding);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('WhatsApp notifyFindingCreated failed: ' . $e->getMessage());
        }

        return back()->with('success', 'Finding berhasil ditambahkan & notifikasi WhatsApp terkirim.');
    }
}
