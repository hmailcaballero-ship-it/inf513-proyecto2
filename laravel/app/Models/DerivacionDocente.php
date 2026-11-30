<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Solicitud enviada por correo al docente de la materia (incremento 02). Una fila por intento:
 * guarda los datos efectivamente remitidos. La respuesta la registra el encargado o, con la
 * recepción automática activa (incremento 03), el sistema al leerla del buzón con Gmail API.
 */
class DerivacionDocente extends Model
{
    public const ENVIADO = 'enviado';

    public const FALLIDO = 'fallido';

    /** Origen de la respuesta (incremento 03): registrada por el encargado o recibida por Gmail API. */
    public const ORIGEN_MANUAL = 'manual';

    public const ORIGEN_GMAIL = 'gmail';

    protected $table = 'derivaciones_docentes';

    protected $fillable = [
        'ticket_id', 'encargado_id', 'docente_id', 'registro_estudiante', 'materia', 'correo_docente',
        'asunto', 'detalle', 'estado_envio', 'enviado_at', 'respuesta_docente', 'respondido_at',
        'referencia_correo', 'origen_respuesta', 'gmail_mensaje_id',
    ];

    protected function casts(): array
    {
        return [
            'enviado_at' => 'datetime',
            'respondido_at' => 'datetime',
        ];
    }

    /**
     * Message-ID único del correo al docente (sin los signos < >). El dominio solo lo identifica;
     * las respuestas lo devuelven en In-Reply-To/References.
     */
    public static function nuevaReferencia(): string
    {
        return 'derivacion.'.Str::uuid()->toString().'@helpdesk-dedte.uagrm.edu.bo';
    }

    /** Enviada y sin respuesta registrada (índice derivaciones_docentes_una_abierta_uq). */
    public function scopeAbiertas(Builder $query): Builder
    {
        return $query->where('estado_envio', self::ENVIADO)->whereNull('respondido_at');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function encargado(): BelongsTo
    {
        return $this->belongsTo(User::class, 'encargado_id');
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'docente_id');
    }
}
