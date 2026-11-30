<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Solicitud de derivación externa de N2, revisada por el Director.
 * Tipo A: técnica (se espera respuesta externa). Tipo B: administrativa (se orienta al usuario).
 */
class Derivacion extends Model
{
    public const TECNICA = 'A';

    public const ADMINISTRATIVA = 'B';

    protected $table = 'derivaciones';

    public $timestamps = false;

    protected $fillable = [
        'ticket_id', 'derivacion_anterior_id', 'solicitante_id', 'unidad_id', 'director_id', 'tipo',
        'informe', 'justificacion', 'decision', 'observacion', 'respuesta_externa',
        'fecha_solicitud', 'fecha_revision', 'fecha_respuesta_externa',
    ];

    protected function casts(): array
    {
        return [
            'fecha_solicitud' => 'datetime',
            'fecha_revision' => 'datetime',
            'fecha_respuesta_externa' => 'datetime',
        ];
    }

    /** Pendiente de revisión, o técnica aprobada sin respuesta externa (índice derivaciones_una_abierta_uq). */
    public function scopeAbiertas(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('decision', 'pendiente')
            ->orWhere(fn ($q) => $q->where('decision', 'aprobada')->where('tipo', self::TECNICA)->whereNull('fecha_respuesta_externa')));
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function unidad(): BelongsTo
    {
        return $this->belongsTo(UnidadExterna::class, 'unidad_id');
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitante_id');
    }

    public function director(): BelongsTo
    {
        return $this->belongsTo(User::class, 'director_id');
    }
}
