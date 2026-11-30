<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Estados aprobados: abierto, en_atencion, pendiente_aprobacion y espera_externa (pausan
 * el plazo técnico), resuelto y cancelado (finales).
 */
class Estado extends Model
{
    public const ABIERTO = 'abierto';

    public const EN_ATENCION = 'en_atencion';

    public const PENDIENTE_APROBACION = 'pendiente_aprobacion';

    public const ESPERA_EXTERNA = 'espera_externa';

    public const RESUELTO = 'resuelto';

    public const CANCELADO = 'cancelado';

    protected $table = 'estados';

    public $timestamps = false;

    protected $fillable = ['codigo', 'nombre', 'orden', 'pausa_tiempo', 'es_final'];

    protected function casts(): array
    {
        return ['pausa_tiempo' => 'boolean', 'es_final' => 'boolean'];
    }

    public static function idDe(string $codigo): int
    {
        return static::where('codigo', $codigo)->value('id');
    }

    /** @return list<int> */
    public static function idsNoFinales(): array
    {
        return static::where('es_final', false)->pluck('id')->all();
    }
}
