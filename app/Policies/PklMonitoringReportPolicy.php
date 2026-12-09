<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PklMonitoringReport;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class PklMonitoringReportPolicy
{
    use HandlesAuthorization;

    protected function isAdminOrWaka(User $user): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);
    }

    protected function isSuperAdmin(User $user): bool
    {
        return $user->hasRole('Super Admin') || $user->role?->name === 'Super Admin';
    }

    public function viewAny(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isAdminOrWaka($authUser)) {
            return true;
        }

        return $authUser->isPklSupervisor() || $authUser->isIndustryMentor();
    }

    public function view(AuthUser $authUser, PklMonitoringReport $report): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isAdminOrWaka($authUser)) {
            return true;
        }

        if ($authUser->isIndustryMentor()) {
            return in_array((int) $report->dudi_id, $authUser->getManagedDudiIds(), true);
        }

        if ($report->teacher_id === $authUser->id) {
            return true;
        }

        if ($authUser->isPklSupervisor()) {
            return $authUser->supervisedPklPlacements()
                ->where('dudi_id', $report->dudi_id)
                ->where('status', '!=', 'Dibatalkan')
                ->exists();
        }

        return false;
    }

    public function create(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isSuperAdmin($authUser)) {
            return true;
        }

        return $authUser->isPklSupervisor();
    }

    public function update(AuthUser $authUser, PklMonitoringReport $report): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isSuperAdmin($authUser)) {
            return true;
        }

        return $authUser->isPklSupervisor() && $report->teacher_id === $authUser->id;
    }

    public function delete(AuthUser $authUser, PklMonitoringReport $report): bool
    {
        return $this->update($authUser, $report);
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser instanceof User && $this->isSuperAdmin($authUser);
    }
}
