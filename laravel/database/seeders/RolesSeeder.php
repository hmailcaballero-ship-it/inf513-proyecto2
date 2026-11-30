<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles del sistema (Spatie Permission). Los permisos se definen con cada caso de uso.
 */
class RolesSeeder extends Seeder
{
    public const ROLES = ['director', 'soporte_n1', 'soporte_n2', 'usuario'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ROLES as $rol) {
            Role::findOrCreate($rol, 'web');
        }
    }
}
