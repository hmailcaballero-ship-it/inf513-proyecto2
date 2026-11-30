<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Prioridad extends Model
{
    protected $table = 'prioridades';

    public $timestamps = false;

    protected $fillable = ['codigo', 'nombre', 'orden'];

    public static function idDe(string $codigo): int
    {
        return static::where('codigo', $codigo)->value('id');
    }
}
