<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogos base. Idempotente: se puede ejecutar varias veces (upsert por código).
 */
class CatalogosSeeder extends Seeder
{
    public function run(): void
    {
        // Perfiles del rol Usuario: mismos permisos, interfaz adaptable.
        DB::table('perfiles')->upsert([
            ['codigo' => 'administrativo', 'nombre' => 'Administrativo', 'activo' => true],
            ['codigo' => 'docente',        'nombre' => 'Docente',        'activo' => true],
            ['codigo' => 'universitario',  'nombre' => 'Universitario',  'activo' => true],
            ['codigo' => 'visitante',      'nombre' => 'Visitante',      'activo' => true],
        ], ['codigo'], ['nombre', 'activo']);

        DB::table('prioridades')->upsert([
            ['codigo' => 'alta',  'nombre' => 'Alta',  'orden' => 1],
            ['codigo' => 'media', 'nombre' => 'Media', 'orden' => 2],
            ['codigo' => 'baja',  'nombre' => 'Baja',  'orden' => 3],
        ], ['codigo'], ['nombre', 'orden']);

        // Ámbitos de atención del DEDTE. El Director puede agregar más desde Catálogos.
        foreach ([
            'Plataformas educativas' => 'Plataformas y sistemas institucionales de apoyo a la enseñanza y el aprendizaje.',
            'Aulas virtuales' => 'Acceso, configuración y uso de las aulas virtuales de las materias.',
            'Servicios tecnológicos' => 'Otros servicios tecnológicos que brinda el DEDTE a la comunidad universitaria.',
        ] as $nombre => $descripcion) {
            DB::table('categorias')->updateOrInsert(['nombre' => $nombre], ['descripcion' => $descripcion, 'activo' => true]);
        }

        // pausa_tiempo: el plazo técnico se detiene (aprobación del Director, respuesta externa).
        // es_final: el ticket concluyó; su tramo no cuenta tiempo.
        DB::table('estados')->upsert([
            ['codigo' => 'abierto',              'nombre' => 'Abierto',                        'orden' => 1, 'pausa_tiempo' => false, 'es_final' => false],
            ['codigo' => 'en_atencion',          'nombre' => 'En atención',                    'orden' => 2, 'pausa_tiempo' => false, 'es_final' => false],
            ['codigo' => 'pendiente_aprobacion', 'nombre' => 'Pendiente de aprobación',        'orden' => 3, 'pausa_tiempo' => true,  'es_final' => false],
            ['codigo' => 'espera_externa',       'nombre' => 'En espera de respuesta externa', 'orden' => 4, 'pausa_tiempo' => true,  'es_final' => false],
            ['codigo' => 'resuelto',             'nombre' => 'Resuelto',                       'orden' => 5, 'pausa_tiempo' => false, 'es_final' => true],
            ['codigo' => 'cancelado',            'nombre' => 'Cancelado',                      'orden' => 6, 'pausa_tiempo' => false, 'es_final' => true],
        ], ['codigo'], ['nombre', 'orden', 'pausa_tiempo', 'es_final']);
    }
}
