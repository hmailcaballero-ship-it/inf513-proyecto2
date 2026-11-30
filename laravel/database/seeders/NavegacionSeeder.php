<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\Pagina;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

/**
 * Páginas del frontend (contador de visitas) y menús dinámicos con su permiso.
 * Idempotente.
 */
class NavegacionSeeder extends Seeder
{
    private const PAGINAS = [
        '/' => 'Inicio',
        '/asistente' => 'Asistente virtual',
        '/faq' => 'Preguntas frecuentes',
        '/login' => 'Iniciar sesión',
        '/registro' => 'Registro',
        '/verificar-correo' => 'Verificar correo',
        '/olvide-contrasena' => 'Recuperar contraseña',
        '/restablecer-contrasena' => 'Restablecer contraseña',
        '/perfil' => 'Mi perfil',
        '/notificaciones' => 'Notificaciones',
        '/tickets' => 'Tickets',
        '/tickets/nuevo' => 'Nuevo ticket',
        '/tickets/:codigo' => 'Detalle del ticket',
        '/derivaciones' => 'Derivaciones',
        '/usuarios' => 'Usuarios',
        '/usuarios/nuevo' => 'Nuevo usuario',
        '/usuarios/:id' => 'Editar usuario',
        '/catalogos' => 'Catálogos',
        '/gestion-faq' => 'Gestión de la base de conocimiento',
        '/reportes' => 'Reportes y estadísticas',
        '/bitacora' => 'Bitácora',
    ];

    /** [nombre, ruta|null, icono, orden, permiso|null, hijos] */
    private const MENUS = [
        ['Inicio', '/', 'inicio', 10, null, []],
        ['Tickets', '/tickets', 'tickets', 20, 'tickets.ver', []],
        ['Nuevo ticket', '/tickets/nuevo', 'nuevo', 30, 'tickets.crear', []],
        ['Derivaciones', '/derivaciones', 'derivaciones', 40, 'derivaciones.revisar', []],
        ['Asistente virtual', '/asistente', 'asistente', 50, null, []],
        ['Base de conocimiento', '/faq', 'faq', 60, null, []],
        ['Reportes', '/reportes', 'reportes', 70, 'reportes.ver', []],
        ['Administración', null, 'administracion', 80, null, [
            ['Usuarios', '/usuarios', 'usuarios', 1, 'usuarios.ver'],
            ['Catálogos', '/catalogos', 'catalogos', 2, 'catalogos.gestionar'],
            ['Gestión de FAQ', '/gestion-faq', 'faq', 3, 'faq.gestionar'],
            ['Bitácora', '/bitacora', 'bitacora', 4, 'bitacora.ver'],
        ]],
    ];

    public function run(): void
    {
        foreach (self::PAGINAS as $ruta => $nombre) {
            Pagina::updateOrCreate(['ruta' => $ruta], ['nombre' => $nombre]);
        }

        $paginas = Pagina::pluck('id', 'ruta');
        $permisos = Permission::pluck('id', 'name');

        foreach (self::MENUS as [$nombre, $ruta, $icono, $orden, $permiso, $hijos]) {
            $padre = Menu::updateOrCreate(
                ['nombre' => $nombre, 'padre_id' => null],
                ['pagina_id' => $ruta ? $paginas[$ruta] : null, 'icono' => $icono, 'orden' => $orden,
                    'permiso_id' => $permiso ? $permisos[$permiso] : null, 'activo' => true],
            );

            foreach ($hijos as [$hNombre, $hRuta, $hIcono, $hOrden, $hPermiso]) {
                Menu::updateOrCreate(
                    ['nombre' => $hNombre, 'padre_id' => $padre->id],
                    ['pagina_id' => $paginas[$hRuta], 'icono' => $hIcono, 'orden' => $hOrden,
                        'permiso_id' => $permisos[$hPermiso], 'activo' => true],
                );
            }
        }
    }
}
