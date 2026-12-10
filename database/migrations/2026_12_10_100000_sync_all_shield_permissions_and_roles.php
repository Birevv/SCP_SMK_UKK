<?php

use App\Support\ShieldPermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Pastikan seluruh permission yang terdeteksi Filament Shield tersedia di database
        foreach (ShieldPermissionCatalog::allPermissions() as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        // 2. Bersihkan permission usang yang sudah di-exclude dari Filament Shield (mis. View:Dashboard)
        Permission::where('guard_name', 'web')
            ->whereIn('name', ShieldPermissionCatalog::OBSOLETE_PERMISSIONS)
            ->delete();

        // 3. Sinkronkan permission default untuk setiap role standar secara idempoten
        $defaultPermissionsByRole = ShieldPermissionCatalog::defaultRolePermissions();
        $newlyTransitionedByRole = ShieldPermissionCatalog::newlyTransitionedRolePermissions();

        foreach ($defaultPermissionsByRole as $roleName => $defaultPermissions) {
            $role = Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);

            // Jika role belum memiliki permission sama sekali (mis. Pembimbing Industri atau DB baru),
            // berikan seluruh paket permission defaultnya.
            if ($role->permissions()->doesntExist()) {
                $role->givePermissionTo($defaultPermissions);

                continue;
            }

            // Untuk role produksi yang sudah dikonfigurasi sebelumnya, hanya tambahkan permission baru
            // yang sebelumnya hardcode di kode tanpa mengganggu perubahan manual Super Admin.
            $toBackfill = $newlyTransitionedByRole[$roleName] ?? [];
            if (! empty($toBackfill)) {
                $role->givePermissionTo($toBackfill);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Sengaja tidak menghapus role atau permission produksi agar tidak memutus akses pengguna aktif.
    }
};
