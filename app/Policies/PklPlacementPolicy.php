<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PklPlacement;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class PklPlacementPolicy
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
        if (! $authUser instanceof User || ! $authUser->can('ViewAny:PklPlacement')) {
            return false;
        }

        if ($this->isTeacherOnlyRole($authUser)
            && ! $authUser->can('Create:PklPlacement')
            && ! $authUser->can('Update:PklPlacement')) {
            return $authUser->isPklSupervisor();
        }

        return true;
    }

    public function view(AuthUser $authUser, PklPlacement $pklPlacement): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('View:PklPlacement')) {
            return false;
        }

        if ($this->isSchoolWideRole($authUser) || $authUser->can('Update:PklPlacement')) {
            return true;
        }

        if ($authUser->isIndustryMentor()) {
            return in_array((int) $pklPlacement->dudi_id, $authUser->getManagedDudiIds(), true);
        }

        if ($this->isTeacherOnlyRole($authUser)) {
            return $pklPlacement->supervisor_teacher_id === $authUser->id;
        }

        if ($authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa') {
            return $pklPlacement->student_id === $authUser->id;
        }

        return true;
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:PklPlacement');
    }

    public function update(AuthUser $authUser, PklPlacement $pklPlacement): bool
    {
        return $authUser->can('Update:PklPlacement');
    }

    public function delete(AuthUser $authUser, PklPlacement $pklPlacement): bool
    {
        return $authUser->can('Delete:PklPlacement');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:PklPlacement');
    }

    public function restore(AuthUser $authUser, PklPlacement $pklPlacement): bool
    {
        return $authUser->can('Restore:PklPlacement');
    }

    public function forceDelete(AuthUser $authUser, PklPlacement $pklPlacement): bool
    {
        return $authUser->can('ForceDelete:PklPlacement');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:PklPlacement');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:PklPlacement');
    }

    public function replicate(AuthUser $authUser, PklPlacement $pklPlacement): bool
    {
        return $authUser->can('Replicate:PklPlacement');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:PklPlacement');
    }
}
