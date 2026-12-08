<?php

namespace Database\Seeders;

use App\Enums\StaffPermission;
use App\Enums\StaffRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Staff roles and their default permissions (spec page I4). Safe to re-run.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (StaffPermission::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        foreach (StaffRole::cases() as $role) {
            $granted = collect(StaffPermission::cases())
                ->filter(fn (StaffPermission $p) => in_array($role, $p->defaultRoles(), true))
                ->map->value
                ->values()
                ->all();

            Role::findOrCreate($role->value, 'web')->syncPermissions($granted);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
