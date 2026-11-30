<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Unidad universitaria a la que se deriva un ticket. No tiene acceso al sistema.
 */
class UnidadExterna extends Model
{
    protected $table = 'unidades_externas';

    public $timestamps = false;

    protected $fillable = ['nombre', 'descripcion', 'contacto', 'ubicacion', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('activo', true);
    }
}
