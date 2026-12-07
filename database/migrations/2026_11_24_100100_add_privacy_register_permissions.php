<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        Permissions::MANAGE_DATA_BREACHES,
        Permissions::MANAGE_SUBJECT_REQUESTS,
        Permissions::MANAGE_PROCESSING_ACTIVITIES,
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permissions = array_map(fn (string $name) => Permission::findOrCreate($name, 'web'), self::PERMISSIONS);
        foreach (['super_admin', 'company_admin', 'reviewer'] as $role) {
            Role::findOrCreate($role, 'web')->givePermissionTo($permissions);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
