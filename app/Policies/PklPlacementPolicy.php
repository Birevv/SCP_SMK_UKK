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

        if ($this->isPklManager($authUser)) {
            return true;
        }

        if ($authUser->isIndustryMentor()) {
            return true;
        }

        return $authUser->isPklSupervisor();
    }

    public function view(AuthUser $authUser, PklPlacement $pklPlacement): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($this->isPklManager($authUser)) {
            return true;
        }

        if ($authUser->isIndustryMentor()) {
            return in_array((int) $pklPlacement->dudi_id, $authUser->getManagedDudiIds(), true);
        }

        return $pklPlacement->supervisor_teacher_id === $authUser->id;
    }

    public function create(AuthUser $authUser): bool
    {
        return $this->isPklManager($authUser);
    }

    public function update(AuthUser $authUser, PklPlacement $pklPlacement): bool
    {
        return $this->isPklManager($authUser);
    }

    public function delete(AuthUser $authUser, PklPlacement $pklPlacement): bool
    {
        return $this->isPklManager($authUser);
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $this->isPklManager($authUser) || $authUser->can('DeleteAny:PklPlacement');
    }
}
