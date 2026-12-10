<?php

declare(strict_types=1);

namespace App\Support;

use Spatie\Permission\PermissionRegistrar;

class PermissionHelper
{
    /**
     * @var array<string, int>|null
     */
    protected static ?array $permissions = null;

    public static function clearCache(): void
    {
        static::$permissions = null;
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Determine if a permission exists in the system without hitting the database repeatedly.
     */
    public static function exists(string $permission): bool
    {
        return app(PermissionRegistrar::class)
            ->getPermissions()
            ->contains('name', $permission);
    }

    /**
     * Check whether a user explicitly holds a permission via Spatie roles/direct permissions
     * without being bypassed by Laravel Gate::before (useful for role-specific widgets & pages).
     */
    public static function hasExplicitPermission(object $user, string $permission): bool
    {
        if (! static::exists($permission)) {
            return false;
        }

        if (method_exists($user, 'checkPermissionTo') && $user->checkPermissionTo($permission)) {
            return true;
        }

        if (isset($user->role) && $user->role && method_exists($user->role, 'checkPermissionTo')) {
            return (bool) $user->role->checkPermissionTo($permission);
        }

        return false;
    }
}
