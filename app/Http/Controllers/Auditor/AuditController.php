<?php

namespace App\Http\Controllers\Auditor;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Audit::forAuditor($request->user()->id)
            ->with(['store', 'category', 'latestClosureRequest.requester'])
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

        $audits = $query->get()
            ->map(fn ($audit) => [
                'id'              => $audit->id,
                'audit_number'    => $audit->audit_number,
                'title'           => $audit->title,
                'category'        => $audit->category?->name ?? '—',
                'category_id'     => $audit->category_id,
                'audit_type'      => $audit->audit_type,
                'store'           => $audit->store->name,
                'store_code'      => $audit->store->code,
                'store_area'      => $audit->store->area,
                'audit_date'      => $audit->audit_date->format('d M Y'),
                'audit_date_raw'  => $audit->audit_date->format('Y-m-d'),
                'status'          => $audit->status,
                'findings_count'  => $audit->findings_count,
                'notes'           => $audit->notes,
                'closure_request' => $audit->latestClosureRequest ? [
                    'id'             => $audit->latestClosureRequest->id,
                    'status'         => $audit->latestClosureRequest->status,
                    'token'          => $audit->latestClosureRequest->token,
                    'requested_at'   => $audit->latestClosureRequest->created_at?->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB',
                    'requester_name' => $audit->latestClosureRequest->requester?->name,
                    'review_note'    => $audit->latestClosureRequest->review_note,
                ] : null,
            ]);

        return Inertia::render('Auditor/Audits/Index', [
            'audits'     => $audits,
            'categories' => \App\Models\AuditCategory::active()->orderBy('name')->get(['id', 'name', 'audit_types']),
            'filters'    => [
                'category_id'     => $request->query('category_id', ''),
                'audit_type'      => $request->query('audit_type', ''),
                'date_from'       => $request->query('date_from', ''),
                'date_to'         => $request->query('date_to', ''),
                'month'           => $request->query('month', ''),
                'year'            => $request->query('year', ''),
                'findings_filter' => $findingsFilter,
            ],
        ]);
    }

    public function show(Request $request, Audit $audit): Response
    {
        $this->authorize('view', $audit);

        $audit->load([
            'category',
            'store',
            'auditor',
            'auditors',
            'latestClosureRequest.requester',
            'latestClosureRequest.reviewer',
            'documents.uploader',
            'findings.category',
            'findings.sop',
            'findings.actionPlan',
            'findings.evidences.uploader',
        ]);

        return Inertia::render('Auditor/Audits/Show', [
            'audit' => [
                'id'              => $audit->id,
                'audit_number'    => $audit->audit_number,
                'title'           => $audit->title,
                'category'        => $audit->category?->name,
                'category_id'     => $audit->category_id,
                'audit_type'      => $audit->audit_type,
                'store'           => $audit->store?->only(['name', 'code', 'business_entity', 'type', 'area', 'regional']) ?? ['name' => '—', 'code' => '—'],
                'auditor'         => $audit->auditor?->only(['id', 'name', 'email']) ?? ['id' => null, 'name' => '—', 'email' => ''],
                'auditors'        => $audit->auditors->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email]),
                'audit_date'      => $audit->audit_date?->format('d M Y') ?? '—',
                'status'          => $audit->status,
                'notes'           => $audit->notes,
                'closure_request' => $audit->latestClosureRequest ? [
                    'id'             => $audit->latestClosureRequest->id,
                    'status'         => $audit->latestClosureRequest->status,
                    'token'          => $audit->latestClosureRequest->token,
                    'requested_at'   => $audit->latestClosureRequest->created_at?->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB',
                    'requester_name' => $audit->latestClosureRequest->requester?->name,
                    'reviewer_name'  => $audit->latestClosureRequest->reviewer?->name,
                    'review_note'    => $audit->latestClosureRequest->review_note,
                ] : null,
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
                'findings'     => $audit->findings->map(fn ($f) => [
                    'id'            => $f->id,
                    'category'      => $f->category?->name ?? '—',
                    'finding_topic' => $f->finding_topic,
                    'sop'           => $f->sop?->only(['code', 'title']),
                    'finding'       => $f->finding,
                    'loss_amount'   => $f->loss_amount,
                    'surplus_amount' => $f->surplus_amount,
                    'severity'      => $f->severity,
                    'status'        => $f->status,
                    'opinion'       => $f->auditor_opinion,
                    'recommendation' => $f->recommendation,
                    'action_plan'   => $f->actionPlan,
                    'evidences'     => $f->evidences->map(fn ($e) => [
                        'id'                  => $e->id,
                        'description'         => $e->description,
                        'verification_status' => $e->verification_status,
                        'uploaded_by'         => $e->uploader?->name ?? 'System',
                        'uploaded_at'         => $e->created_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB',
                        'file_url'            => $e->file_url,
                    ]),
                ]),
            ],
        ]);
    }
}
