<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mensaje de un ticket. 'interna': nota visible solo para el personal del DEDTE.
 */
class Mensaje extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'mensajes';

    protected $fillable = ['ticket_id', 'remitente_id', 'contenido', 'visibilidad'];

    public function remitente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'remitente_id');
    }

    public function adjuntos(): HasMany
    {
        return $this->hasMany(Adjunto::class);
    }
}
