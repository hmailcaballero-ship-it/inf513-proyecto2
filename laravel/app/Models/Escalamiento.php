<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Transferencia justificada entre niveles: 'escalamiento' (N1 a N2) o 'devolucion' (N2 a N1).
 */
class Escalamiento extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'escalamientos';

    protected $fillable = [
        'ticket_id', 'tipo', 'origen_id', 'destino_id', 'nivel_origen', 'nivel_destino',
        'diagnostico', 'acciones_realizadas', 'justificacion',
    ];

    public function origen(): BelongsTo
    {
        return $this->belongsTo(User::class, 'origen_id');
    }

    public function destino(): BelongsTo
    {
        return $this->belongsTo(User::class, 'destino_id');
    }
}
