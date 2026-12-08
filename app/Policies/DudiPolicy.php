<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Dudi;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class DudiPolicy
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
        return $this->isPklManager($authUser);
    }

    public function view(AuthUser $authUser, Dudi $dudi): bool
    {
        return $this->isPklManager($authUser);
    }

    public function create(AuthUser $authUser): bool
    {
        return $this->isPklManager($authUser);
    }

    public function update(AuthUser $authUser, Dudi $dudi): bool
    {
        return $this->isPklManager($authUser);
    }

    public function delete(AuthUser $authUser, Dudi $dudi): bool
    {
        return $this->isPklManager($authUser);
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $this->isPklManager($authUser) || $authUser->can('DeleteAny:Dudi');
    }
}
