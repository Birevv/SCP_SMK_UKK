<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PklAssessment;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class PklAssessmentPolicy
{
    use HandlesAuthorization;

    protected function isSchoolWideRole(User $user): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);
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
        if (! $authUser instanceof User || ! $authUser->can('ViewAny:PklAssessment')) {
            return false;
        }

        if ($authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa') {
            return $authUser->hasPklPlacement();
        }

        if ($this->isTeacherOnlyRole($authUser)
            && ! $authUser->can('Create:PklAssessment')
            && ! $authUser->can('Update:PklAssessment')) {
            return $authUser->isPklSupervisor();
        }

        return true;
    }

    public function view(AuthUser $authUser, PklAssessment $assessment): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('View:PklAssessment')) {
            return false;
        }

        if ($this->isSchoolWideRole($authUser)) {
            return true;
        }

        $placement = $assessment->placement;

        if ($authUser->isIndustryMentor()) {
            return $placement !== null && in_array((int) $placement->dudi_id, $authUser->getManagedDudiIds(), true);
        }

        if ($authUser->isPklSupervisor()) {
            return $placement !== null && $placement->supervisor_teacher_id === $authUser->id;
        }

        if ($authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa') {
            return $placement !== null && $placement->student_id === $authUser->id;
        }

        if ($this->isTeacherOnlyRole($authUser)) {
            return false;
        }

        return true;
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser instanceof User && $authUser->can('Create:PklAssessment');
    }

    public function update(AuthUser $authUser, PklAssessment $assessment): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('Update:PklAssessment')) {
            return false;
        }

        if ($authUser->isIndustryMentor()) {
            return $assessment->placement !== null
                && in_array((int) $assessment->placement->dudi_id, $authUser->getManagedDudiIds(), true);
        }

        return true;
    }

    public function delete(AuthUser $authUser, PklAssessment $assessment): bool
    {
        return $authUser instanceof User && $authUser->can('Delete:PklAssessment');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser instanceof User && $authUser->can('DeleteAny:PklAssessment');
    }

    public function restore(AuthUser $authUser, PklAssessment $assessment): bool
    {
        return $authUser->can('Restore:PklAssessment');
    }

    public function forceDelete(AuthUser $authUser, PklAssessment $assessment): bool
    {
        return $authUser->can('ForceDelete:PklAssessment');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:PklAssessment');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:PklAssessment');
    }

    public function replicate(AuthUser $authUser, PklAssessment $assessment): bool
    {
        return $authUser->can('Replicate:PklAssessment');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:PklAssessment');
    }
}
