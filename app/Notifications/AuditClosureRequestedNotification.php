<?php

namespace App\Notifications;

use App\Models\AuditClosureRequest;
use Illuminate\Notifications\Notification;

class AuditClosureRequestedNotification extends Notification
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
        $req->loadMissing(['audit.store', 'audit.category', 'requester']);

        $audit = $req->audit;
        $storeName = $audit?->store?->name ?? 'Unit Audit';
        $requesterName = $req->requester?->name ?? 'Staff Audit';

        return [
            'kind'               => 'closure_approval',
            'closure_request_id' => $req->id,
            'audit_id'           => $audit?->id,
            'audit_number'       => $audit?->audit_number,
            'title'              => 'Request Approval Closed Audit',
            'message'            => "{$requesterName} mengajukan approval Closed untuk {$audit?->audit_number} — {$storeName}",
            'url'                => route('audit-approval.show', $req->token, false),
        ];
    }

    public static function dispatchToCoordinators(AuditClosureRequest $closureRequest): void
    {
        $coordinators = \App\Models\User::whereHas('roles', fn ($q) => $q->where('name', 'coordinator'))
            ->where('is_active', true)
            ->get();

        $notification = new self($closureRequest);
        foreach ($coordinators as $coordinator) {
            $coordinator->notify($notification);
        }
    }
}
