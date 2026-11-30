<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos RBAC por caso de uso. Idempotente: sincroniza los permisos de cada rol.
 */
class PermisosSeeder extends Seeder
{
    /** @var array<string, list<string>> permiso => roles */
    public const PERMISOS = [
        // CU1. Gestión de Usuarios
        'usuarios.ver' => ['director'],
        'usuarios.crear' => ['director'],
        'usuarios.editar' => ['director'],
        // CU3-CU6. Tickets
        'tickets.ver' => ['director', 'soporte_n1', 'soporte_n2', 'usuario'],
        'tickets.crear' => ['usuario'],
        'tickets.atender' => ['soporte_n1', 'soporte_n2'],
        'tickets.escalar' => ['soporte_n1'],
        'tickets.devolver' => ['soporte_n2'],
        'tickets.derivar' => ['soporte_n2'],
        'tickets.supervisar' => ['director'],
        'derivaciones.revisar' => ['director'],
        'catalogos.gestionar' => ['director'],
        // CU7. Base de conocimiento
        'faq.gestionar' => ['director', 'soporte_n1', 'soporte_n2'],
        // CU8. Reportes y auditoría
        'reportes.ver' => ['director'],
        'bitacora.ver' => ['director'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $porRol = [];
        foreach (self::PERMISOS as $nombre => $roles) {
            Permission::findOrCreate($nombre, 'web');
            foreach ($roles as $rol) {
                $porRol[$rol][] = $nombre;
            }
        }

        foreach ($porRol as $rol => $permisos) {
            Role::findByName($rol, 'web')->syncPermissions($permisos);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
