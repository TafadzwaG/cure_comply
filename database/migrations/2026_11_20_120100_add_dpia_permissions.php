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
        $manage = Permission::findOrCreate(Permissions::MANAGE_DPIAS, 'web');
        $review = Permission::findOrCreate(Permissions::REVIEW_DPIAS, 'web');
        Role::findOrCreate('super_admin', 'web')->givePermissionTo([$manage, $review]);
        Role::findOrCreate('company_admin', 'web')->givePermissionTo($manage);
        Role::findOrCreate('reviewer', 'web')->givePermissionTo($review);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', [Permissions::MANAGE_DPIAS, Permissions::REVIEW_DPIAS])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
