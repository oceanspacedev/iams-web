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
        if ($user->isMonitoringCategoryUnrestricted()) {
            return true;
        }

        if ($user->hasCategoryScopedFindings()) {
            $monitoredCatIds = $user->monitoredCategoryIds();
            if (!empty($monitoredCatIds)) {
                return in_array((int) ($finding->audit?->category_id ?? $finding->category_id), $monitoredCatIds, true);
            }

            if ($user->hasRole('coordinator')) {
                return true;
            }

            return $this->canAuditorAccessFinding($user, $finding);
        }

        if ($user->can('finding.view-all')) {
            return true;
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
        if ($user->isMonitoringCategoryUnrestricted()) {
            return true;
        }

        if ($user->hasCategoryScopedFindings()) {
            $monitoredCatIds = $user->monitoredCategoryIds();
            if (!empty($monitoredCatIds) && !in_array((int) ($finding->audit?->category_id ?? $finding->category_id), $monitoredCatIds, true)) {
                return false;
            }

            if ($user->hasRole('coordinator')) {
                return true;
            }

            return $this->canAuditorAccessFinding($user, $finding);
        }

        if ($user->can('finding.view-all')) {
            return true;
        }

        return false;
    }

    public function delete(User $user, Finding $finding): bool
    {
        if ($user->isMonitoringCategoryUnrestricted()) {
            return true;
        }

        if ($user->hasCategoryScopedFindings()) {
            $monitoredCatIds = $user->monitoredCategoryIds();
            if (!empty($monitoredCatIds) && !in_array((int) ($finding->audit?->category_id ?? $finding->category_id), $monitoredCatIds, true)) {
                return false;
            }

            if ($user->hasRole('coordinator')) {
                return true;
            }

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
