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

    protected function isPklManager(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        return $authUser->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($authUser->role?->name, ['Super Admin', 'Waka Kurikulum'], true);
    }

    public function viewAny(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isPklManager($authUser) || $authUser->isIndustryMentor() || $authUser->isPklSupervisor()) {
            return true;
        }

        if ($authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa') {
            return $authUser->pklPlacements()->exists();
        }

        return false;
    }

    public function view(AuthUser $authUser, PklAssessment $assessment): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isPklManager($authUser)) {
            return true;
        }

        $placement = $assessment->placement;
        if (! $placement) {
            return false;
        }

        if ($authUser->isIndustryMentor()) {
            return $authUser->managedDudis()->whereKey($placement->dudi_id)->exists();
        }

        if ($authUser->isPklSupervisor()) {
            return $placement->supervisor_teacher_id === $authUser->id;
        }

        if ($authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa') {
            return $placement->student_id === $authUser->id;
        }

        return false;
    }

    public function create(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        return $this->isPklManager($authUser) || $authUser->isIndustryMentor();
    }

    public function update(AuthUser $authUser, PklAssessment $assessment): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isPklManager($authUser)) {
            return true;
        }

        if ($authUser->isIndustryMentor() && $assessment->placement) {
            return $authUser->managedDudis()->whereKey($assessment->placement->dudi_id)->exists();
        }

        return false;
    }

    public function delete(AuthUser $authUser, PklAssessment $assessment): bool
    {
        return $this->isPklManager($authUser);
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $this->isPklManager($authUser) || $authUser->can('DeleteAny:PklAssessment');
    }
}
