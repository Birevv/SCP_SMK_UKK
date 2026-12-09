<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PklAssessment;
use App\Models\User;
use App\Support\PermissionHelper;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class PklAssessmentPolicy
{
    use HandlesAuthorization;

    protected function isSuperAdmin(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        return $authUser->hasRole('Super Admin') || $authUser->role?->name === 'Super Admin';
    }

    protected function isWaka(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        return $authUser->hasRole('Waka Kurikulum') || $authUser->role?->name === 'Waka Kurikulum';
    }

    public function viewAny(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isSuperAdmin($authUser) || $this->isWaka($authUser) || $authUser->isIndustryMentor() || $authUser->isPklSupervisor()) {
            return true;
        }

        if ($authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa') {
            return $authUser->hasPklPlacement();
        }

        return PermissionHelper::exists('ViewAny:PklAssessment')
            && $authUser->can('ViewAny:PklAssessment');
    }

    public function view(AuthUser $authUser, PklAssessment $assessment): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isSuperAdmin($authUser) || $this->isWaka($authUser)) {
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

        return PermissionHelper::exists('View:PklAssessment')
            && $authUser->can('View:PklAssessment');
    }

    public function create(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isSuperAdmin($authUser) || $authUser->isIndustryMentor()) {
            return true;
        }

        if (PermissionHelper::exists('Create:PklAssessment')) {
            return $authUser->can('Create:PklAssessment');
        }

        return false;
    }

    public function update(AuthUser $authUser, PklAssessment $assessment): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isSuperAdmin($authUser)) {
            return true;
        }

        if ($authUser->isIndustryMentor()) {
            return $assessment->placement !== null
                && in_array((int) $assessment->placement->dudi_id, $authUser->getManagedDudiIds(), true);
        }

        if (PermissionHelper::exists('Update:PklAssessment')) {
            return $authUser->can('Update:PklAssessment');
        }

        return false;
    }

    public function delete(AuthUser $authUser, PklAssessment $assessment): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isSuperAdmin($authUser)) {
            return true;
        }

        if (PermissionHelper::exists('Delete:PklAssessment')) {
            return $authUser->can('Delete:PklAssessment');
        }

        return false;
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isSuperAdmin($authUser)) {
            return true;
        }

        if (PermissionHelper::exists('DeleteAny:PklAssessment')) {
            return $authUser->can('DeleteAny:PklAssessment');
        }

        return false;
    }
}
