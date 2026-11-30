<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Adjunto extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'adjuntos';

    protected $fillable = ['ticket_id', 'mensaje_id', 'usuario_id', 'nombre_archivo', 'ruta', 'tipo', 'tamano'];

    protected $hidden = ['ruta'];

    protected function casts(): array
    {
        return ['tamano' => 'integer'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function mensaje(): BelongsTo
    {
        return $this->belongsTo(Mensaje::class);
    }
}
