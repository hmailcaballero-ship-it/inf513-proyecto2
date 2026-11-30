<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notificacion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'notificaciones';

    protected $fillable = ['usuario_id', 'ticket_id', 'tipo', 'contenido', 'fecha_lectura'];

    protected function casts(): array
    {
        return ['fecha_lectura' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
