<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Historial inmutable (trigger trg_historial_inmutable). Cada fila es la foto del ticket
 * después del evento: la vista v_tramos_ticket calcula los tramos de atención a partir de ella.
 */
class HistorialTicket extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'historial_tickets';

    protected $fillable = [
        'ticket_id', 'usuario_id', 'accion', 'estado_id', 'nivel', 'responsable_id',
        'valor_anterior', 'valor_nuevo', 'detalle',
    ];

    protected function casts(): array
    {
        return ['valor_anterior' => 'array', 'valor_nuevo' => 'array'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function estado(): BelongsTo
    {
        return $this->belongsTo(Estado::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }
}
