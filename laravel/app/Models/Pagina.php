<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Página del frontend (patrón de ruta) con su contador persistente de visitas,
 * que incrementa el trigger trg_visitas_contador.
 */
class Pagina extends Model
{
    protected $table = 'paginas';

    public $timestamps = false;

    protected $fillable = ['nombre', 'ruta'];

    protected function casts(): array
    {
        return ['contador_visitas' => 'integer'];
    }
}
