<?php

namespace App\Policies;

use App\Models\Finding;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class FindingPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['finding.view-all', 'finding.view-assigned']);
    }

    public function view(User $user, Finding $finding): bool
    {
        if ($user->hasAnyRole(['admin', 'chief', 'asmen', 'coordinator']) || $user->can('finding.view-all')) {
            return true;
        }

        if ($user->isAuditor()) {
            return $this->canAuditorAccessFinding($user, $finding);
        }

        if ($user->isAuditee()) {
            return $user->stores()->where('stores.id', $finding->audit->store_id)->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'chief', 'asmen', 'coordinator', 'auditor']) || $user->can('finding.create');
    }

    public function update(User $user, Finding $finding): bool
    {
        if ($user->hasAnyRole(['admin', 'chief', 'asmen', 'coordinator']) || $user->can('finding.view-all')) {
            return true;
        }

        if ($user->isAuditor()) {
            return $this->canAuditorAccessFinding($user, $finding);
        }

        return false;
    }

    public function delete(User $user, Finding $finding): bool
    {
        if ($user->hasAnyRole(['admin', 'chief', 'asmen', 'coordinator'])) {
            return true;
        }

        if ($user->isAuditor()) {
            return $this->canAuditorAccessFinding($user, $finding);
        }

        return $user->can('finding.delete');
    }

    private function canAuditorAccessFinding(User $user, Finding $finding): bool
    {
        return $finding->audit->auditor_id === $user->id
            || $finding->audit->auditors()->where('users.id', $user->id)->exists()
            || ($finding->audit->auditor_id === null && !$finding->audit->auditors()->exists());
    }

    public function verify(User $user, Finding $finding): bool
    {
        if (! $user->hasPermissionTo('finding.verify')) {
            return false;
        }

        if ($user->hasPermissionTo('finding.view-all')) {
            return true;
        }

        return $finding->audit->auditor_id === $user->id || $finding->audit->auditors()->where('users.id', $user->id)->exists();
    }

    public function close(User $user, Finding $finding): bool
    {
        if ($user->isAuditor()) {
            return false;
        }

        if (! $user->hasPermissionTo('finding.close')) {
            return false;
        }

        return $finding->isCloseable();
    }
}
