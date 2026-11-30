<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tema visual (niños, jóvenes, adultos), modo día/noche y accesibilidad de cada usuario.
 */
class PreferenciaUsuario extends Model
{
    public const CREATED_AT = null;

    public const PREDETERMINADAS = ['tema' => 'adultos', 'modo_visual' => 'auto', 'tamano_fuente' => 100, 'contraste' => false];

    protected $table = 'preferencias_usuario';

    protected $fillable = ['usuario_id', 'tema', 'modo_visual', 'tamano_fuente', 'contraste'];

    protected function casts(): array
    {
        return ['tamano_fuente' => 'integer', 'contraste' => 'boolean'];
    }
}
