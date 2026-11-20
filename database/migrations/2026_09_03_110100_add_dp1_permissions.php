<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ([Permissions::MANAGE_DP1_APPLICATIONS, Permissions::REVIEW_DP1_APPLICATIONS] as $name) {
            $permission = Permission::findOrCreate($name, 'web');
            foreach (['super_admin', 'company_admin'] as $role) {
                Role::findOrCreate($role, 'web')->givePermissionTo($permission);
            }
        }
        Role::findOrCreate('reviewer', 'web')->givePermissionTo(Permissions::REVIEW_DP1_APPLICATIONS);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', [Permissions::MANAGE_DP1_APPLICATIONS, Permissions::REVIEW_DP1_APPLICATIONS])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
