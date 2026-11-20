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

        $managePermission = Permission::findOrCreate(Permissions::MANAGE_DOCUMENTS, 'web');

        Role::findOrCreate('super_admin', 'web')->givePermissionTo($managePermission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = Role::query()->where('name', 'super_admin')->where('guard_name', 'web')->first();

        if ($role && $role->hasPermissionTo(Permissions::MANAGE_DOCUMENTS, 'web')) {
            $role->revokePermissionTo(Permissions::MANAGE_DOCUMENTS);
        }

        Permission::query()->where('name', Permissions::MANAGE_DOCUMENTS)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
