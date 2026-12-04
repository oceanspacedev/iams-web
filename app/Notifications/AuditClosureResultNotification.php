<?php

namespace App\Notifications;

use App\Models\AuditClosureRequest;
use Illuminate\Notifications\Notification;

class AuditClosureResultNotification extends Notification
{
    public function __construct(
        private readonly AuditClosureRequest $closureRequest,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $req = $this->closureRequest;
        $req->loadMissing(['audit.store', 'reviewer']);

        $audit = $req->audit;
        $storeName = $audit?->store?->name ?? 'Unit Audit';
        $reviewerName = $req->reviewer?->name ?? 'Koordinator Audit';
        $isApproved = $req->status === 'APPROVED';

        return [
            'kind'               => $isApproved ? 'closure_approved' : 'closure_rejected',
            'closure_request_id' => $req->id,
            'audit_id'           => $audit?->id,
            'title'              => $isApproved ? 'Approval Closed Disetujui' : 'Request Approval Dikembalikan',
            'message'            => $isApproved
                ? "{$audit?->audit_number} ({$storeName}) telah di-approve Closed oleh {$reviewerName}."
                : "{$audit?->audit_number} ({$storeName}) dikembalikan oleh {$reviewerName}." . ($req->review_note ? " Catatan: {$req->review_note}" : ''),
            'url'                => $audit ? route('auditor.audits.show', $audit->id, false) : route('dashboard', [], false),
        ];
    }
}
