<?php

namespace App\Notifications;

use App\Models\Audit;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class AuditScheduledNotification extends Notification
{
    public function __construct(
        private readonly Audit $audit,
        private readonly ?User $createdBy = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $audit = $this->audit;
        $audit->loadMissing(['store', 'category', 'auditor', 'auditors']);

        $storeName = $audit->store?->name ?? 'Unit Audit';
        $dateLabel = $audit->audit_date?->format('d M Y') ?? '—';
        $catName = $audit->category?->name;
        $isUnassigned = $audit->auditor_id === null && $audit->auditors->isEmpty();

        $parts = ["{$audit->audit_number} — {$storeName} ({$dateLabel})"];
        if ($catName) {
            $parts[] = $catName;
        }
        if ($isUnassigned) {
            $parts[] = 'Belum ada auditor';
        }

        return [
            'kind'         => 'audit_scheduled',
            'audit_id'     => $audit->id,
            'audit_number' => $audit->audit_number,
            'title'        => 'Jadwal Audit Baru',
            'message'      => implode(' · ', $parts),
            'url'          => $notifiable instanceof User ? self::resolveUrlForUser($notifiable, $audit) : '/',
        ];
    }

    public static function dispatchForAudit(Audit $audit, ?User $createdBy = null): void
    {
        $audit->loadMissing(['store.auditees', 'auditor', 'auditors']);

        /** @var Collection<int, User> $recipients */
        $recipients = collect();

        // 1. Assigned auditors (always notify, even if self-assigned)
        $assignedAuditors = collect();
        if ($audit->auditor) {
            $assignedAuditors->push($audit->auditor);
        }
        foreach ($audit->auditors as $member) {
            $assignedAuditors->push($member);
        }
        $assignedAuditors = $assignedAuditors->unique('id');

        if ($assignedAuditors->isNotEmpty()) {
            // Assigned schedule: notify only the selected auditor(s) (not unselected coordinators/auditors)
            $recipients = $recipients->merge($assignedAuditors);
        } else {
            // Unassigned schedule: notify all active coordinators & staff auditors
            $allCoordAndAuditors = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['coordinator', 'auditor']))
                ->where('is_active', true)
                ->get();
            $recipients = $recipients->merge($allCoordAndAuditors);
        }

        // 2. Store auditees
        if ($audit->store && $audit->store->auditees) {
            $recipients = $recipients->merge($audit->store->auditees->where('is_active', true));
        }

        // 3. Admin/Chief/Asmen oversight (excluding creator unless assigned)
        $assignedIds = $assignedAuditors->pluck('id')->all();
        $management = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'chief', 'asmen']))
            ->where('is_active', true)
            ->get()
            ->filter(fn (User $u) => !$createdBy || $u->id !== $createdBy->id || in_array($u->id, $assignedIds, true));

        $recipients = $recipients->merge($management)->unique('id');

        $notification = new self($audit, $createdBy);
        foreach ($recipients as $recipient) {
            $recipient->notify($notification);
        }
    }

    public static function resolveUrlForUser(User $user, Audit $audit): string
    {
        if ($user->hasAnyRole(['admin', 'chief', 'asmen'])) {
            return route('admin.audits.show', $audit->id);
        }
        if ($user->hasRole('coordinator')) {
            return route('coordinator.audits.show', $audit->id);
        }
        if ($user->hasRole('auditor')) {
            return route('auditor.audits.show', $audit->id);
        }
        if ($user->hasRole('auditee')) {
            return route('auditee.audits.show', $audit->id);
        }

        return route('dashboard');
    }
}
