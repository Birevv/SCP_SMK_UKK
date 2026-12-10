<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PklJournal;
use App\Models\User;
use App\Services\PklService;
use Carbon\Carbon;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class PklJournalPolicy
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

    protected function isStudent(User $user): bool
    {
        return $user->hasRole('Siswa') || $user->role?->name === 'Siswa';
    }

    protected function isWaliKelas(User $user): bool
    {
        return $user->hasRole('Wali Kelas') || $user->role?->name === 'Wali Kelas';
    }

    protected function isGuruOnly(User $user): bool
    {
        if ($this->isSchoolWideRole($user) || $user->isIndustryMentor() || $this->isWaliKelas($user)) {
            return false;
        }

        return $user->hasRole('Guru') || $user->role?->name === 'Guru';
    }

    public function viewAny(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('ViewAny:PklJournal')) {
            return false;
        }

        if ($this->isStudent($authUser)) {
            return app(PklService::class)->isStudentInPklWindow($authUser)
                || $authUser->hasPklJournals();
        }

        if ($this->isGuruOnly($authUser)) {
            return $authUser->isPklSupervisor();
        }

        return true;
    }

    public function view(AuthUser $authUser, PklJournal $pklJournal): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('View:PklJournal')) {
            return false;
        }

        if ($this->isSchoolWideRole($authUser)) {
            return true;
        }

        if ($authUser->isIndustryMentor()) {
            $dudiIds = $authUser->getManagedDudiIds();
            if (empty($dudiIds)) {
                return false;
            }

            if ($pklJournal->dudi_id) {
                return in_array($pklJournal->dudi_id, $dudiIds, true)
                    && (! $pklJournal->pkl_placement_id || $pklJournal->placement?->status !== 'Dibatalkan');
            }

            return (bool) $pklJournal->student?->pklPlacements()
                ->whereIn('dudi_id', $dudiIds)
                ->where('status', '!=', 'Dibatalkan')
                ->exists();
        }

        if ($authUser->isPklSupervisor()) {
            $supervisedStudentIds = $authUser->supervisedPklPlacements()
                ->where('status', '!=', 'Dibatalkan')
                ->pluck('student_id')
                ->all();

            if (in_array($pklJournal->student_id, $supervisedStudentIds, true)) {
                return true;
            }
        }

        if ($this->isWaliKelas($authUser)) {
            $classroomIds = $authUser->getPivotClassroomIds();
            if ($authUser->classroom_id) {
                $classroomIds[] = (int) $authUser->classroom_id;
            }

            return in_array((int) $pklJournal->classroom_id, $classroomIds, true);
        }

        if ($this->isStudent($authUser)) {
            return $pklJournal->student_id === $authUser->id;
        }

        if ($this->isGuruOnly($authUser)) {
            return false;
        }

        return true;
    }

    public function create(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('Create:PklJournal')) {
            return false;
        }

        if ($this->isStudent($authUser)) {
            return app(PklService::class)->isStudentInPklWindow($authUser);
        }

        return true;
    }

    public function update(AuthUser $authUser, PklJournal $pklJournal): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('Update:PklJournal')) {
            return false;
        }

        if ($this->isSuperAdmin($authUser)) {
            return true;
        }

        if ($this->isStudent($authUser)) {
            if ($pklJournal->student_id !== $authUser->id || $pklJournal->validation_status === 'approved') {
                return false;
            }

            $deadline = $pklJournal->date->copy()->addDay()->endOfDay();

            return Carbon::now('Asia/Jakarta')->lessThanOrEqualTo($deadline);
        }

        return true;
    }

    public function delete(AuthUser $authUser, PklJournal $pklJournal): bool
    {
        if (! $authUser instanceof User || ! $authUser->can('Delete:PklJournal')) {
            return false;
        }

        if ($this->isSuperAdmin($authUser)) {
            return true;
        }

        if ($this->isStudent($authUser)) {
            if ($pklJournal->student_id !== $authUser->id || $pklJournal->validation_status === 'approved') {
                return false;
            }

            $deadline = $pklJournal->date->copy()->addDay()->endOfDay();

            return Carbon::now('Asia/Jakarta')->lessThanOrEqualTo($deadline);
        }

        return true;
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:PklJournal');
    }

    public function restore(AuthUser $authUser, PklJournal $pklJournal): bool
    {
        return $authUser->can('Restore:PklJournal');
    }

    public function forceDelete(AuthUser $authUser, PklJournal $pklJournal): bool
    {
        return $authUser->can('ForceDelete:PklJournal');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:PklJournal');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:PklJournal');
    }

    public function replicate(AuthUser $authUser, PklJournal $pklJournal): bool
    {
        return $authUser->can('Replicate:PklJournal');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:PklJournal');
    }
}
