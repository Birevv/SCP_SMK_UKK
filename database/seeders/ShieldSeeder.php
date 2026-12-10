<?php

namespace Database\Seeders;

use App\Support\ShieldPermissionCatalog;
use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class ShieldSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        /** @var class-string<Model> $roleModel */
        $roleModel = Utils::getRoleModel();
        /** @var class-string<Model> $permissionModel */
        $permissionModel = Utils::getPermissionModel();

        // 1. Pastikan seluruh permission Shield terdaftar di database
        foreach (ShieldPermissionCatalog::allPermissions() as $permissionName) {
            $permissionModel::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        // 2. Bersihkan permission usang yang sudah di-exclude
        $permissionModel::where('guard_name', 'web')
            ->whereIn('name', ShieldPermissionCatalog::OBSOLETE_PERMISSIONS)
            ->delete();

        // 3. Seed seluruh role beserta daftar permission default-nya
        foreach (ShieldPermissionCatalog::defaultRolePermissions() as $roleName => $permissions) {
            $role = $roleModel::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);

            $permissionModels = collect($permissions)
                ->map(fn (string $permission) => $permissionModel::firstOrCreate([
                    'name' => $permission,
                    'guard_name' => 'web',
                ]))
                ->all();

            $role->syncPermissions($permissionModels);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->command?->info('Shield Seeding Completed.');
    }
}
