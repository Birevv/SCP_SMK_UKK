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

    protected function isSchoolWideRole(User $user): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);
    }

    protected function isSuperAdmin(User $user): bool
    {
        return $user->hasRole('Super Admin') || $user->role?->name === 'Super Admin';
    }

    protected function isTeacherOnlyRole(User $user): bool
    {
        if ($this->isSchoolWideRole($user) || $user->isIndustryMentor()) {
            return false;
        }

        return $user->hasAnyRole(['Guru', 'Wali Kelas', 'Guru BK'])
            || in_array($user->role?->name, ['Guru', 'Wali Kelas', 'Guru BK'], true);
    }

    public function viewAny(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('ViewAny:PklMonitoringReport')) {
            return false;
        }

        if ($this->isTeacherOnlyRole($authUser)) {
            return $authUser->isPklSupervisor();
        }

        return true;
    }

    public function view(AuthUser $authUser, PklMonitoringReport $report): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('View:PklMonitoringReport')) {
            return false;
        }

        if ($this->isSchoolWideRole($authUser)) {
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

        if ($this->isTeacherOnlyRole($authUser) || $authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa') {
            return false;
        }

        return true;
    }

    public function create(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('Create:PklMonitoringReport')) {
            return false;
        }

        if ($this->isTeacherOnlyRole($authUser)) {
            return $authUser->isPklSupervisor();
        }

        return true;
    }

    public function update(AuthUser $authUser, PklMonitoringReport $report): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('Update:PklMonitoringReport')) {
            return false;
        }

        if ($this->isSuperAdmin($authUser)) {
            return true;
        }

        if ($this->isTeacherOnlyRole($authUser)) {
            return $authUser->isPklSupervisor() && $report->teacher_id === $authUser->id;
        }

        return true;
    }

    public function delete(AuthUser $authUser, PklMonitoringReport $report): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('Delete:PklMonitoringReport')) {
            return false;
        }

        if ($this->isSuperAdmin($authUser)) {
            return true;
        }

        if ($this->isTeacherOnlyRole($authUser)) {
            return $authUser->isPklSupervisor() && $report->teacher_id === $authUser->id;
        }

        return true;
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:PklMonitoringReport');
    }

    public function restore(AuthUser $authUser, PklMonitoringReport $report): bool
    {
        return $authUser->can('Restore:PklMonitoringReport');
    }

    public function forceDelete(AuthUser $authUser, PklMonitoringReport $report): bool
    {
        return $authUser->can('ForceDelete:PklMonitoringReport');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:PklMonitoringReport');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:PklMonitoringReport');
    }

    public function replicate(AuthUser $authUser, PklMonitoringReport $report): bool
    {
        return $authUser->can('Replicate:PklMonitoringReport');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:PklMonitoringReport');
    }
}
