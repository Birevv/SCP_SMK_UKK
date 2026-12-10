<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Dudi;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class DudiPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Dudi');
    }

    public function view(AuthUser $authUser, Dudi $dudi): bool
    {
        return $authUser->can('View:Dudi');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Dudi');
    }

    public function update(AuthUser $authUser, Dudi $dudi): bool
    {
        return $authUser->can('Update:Dudi');
    }

    public function delete(AuthUser $authUser, Dudi $dudi): bool
    {
        return $authUser->can('Delete:Dudi');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:Dudi');
    }

    public function restore(AuthUser $authUser, Dudi $dudi): bool
    {
        return $authUser->can('Restore:Dudi');
    }

    public function forceDelete(AuthUser $authUser, Dudi $dudi): bool
    {
        return $authUser->can('ForceDelete:Dudi');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Dudi');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Dudi');
    }

    public function replicate(AuthUser $authUser, Dudi $dudi): bool
    {
        return $authUser->can('Replicate:Dudi');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Dudi');
    }
}
