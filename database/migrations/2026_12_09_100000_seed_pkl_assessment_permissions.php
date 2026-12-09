<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'ViewAny:PklAssessment',
            'View:PklAssessment',
            'Create:PklAssessment',
            'Update:PklAssessment',
            'Delete:PklAssessment',
            'DeleteAny:PklAssessment',
        ];

        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $superAdmin = Role::where('name', 'Super Admin')->where('guard_name', 'web')->first();
        if ($superAdmin) {
            $superAdmin->givePermissionTo($permissions);
        }

        $waka = Role::where('name', 'Waka Kurikulum')->where('guard_name', 'web')->first();
        if ($waka) {
            $waka->givePermissionTo([
                'ViewAny:PklAssessment',
                'View:PklAssessment',
            ]);
            $waka->revokePermissionTo([
                'Create:PklAssessment',
                'Update:PklAssessment',
                'Delete:PklAssessment',
                'DeleteAny:PklAssessment',
            ]);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'ViewAny:PklAssessment',
            'View:PklAssessment',
            'Create:PklAssessment',
            'Update:PklAssessment',
            'Delete:PklAssessment',
            'DeleteAny:PklAssessment',
        ];

        Permission::where('guard_name', 'web')->whereIn('name', $permissions)->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
