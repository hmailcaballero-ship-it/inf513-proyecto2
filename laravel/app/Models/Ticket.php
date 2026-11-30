<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ticket de soporte. El código (DEDTE-000001) lo genera PostgreSQL con fn_codigo_ticket()
 * y la columna busqueda (tsvector) es generada: ninguno de los dos se escribe desde Laravel.
 */
class Ticket extends Model
{
    protected $table = 'tickets';

    protected $fillable = [
        'usuario_id', 'categoria_id', 'responsable_id', 'asunto', 'descripcion',
        'prioridad_id', 'estado_id', 'nivel_actual', 'fecha_resolucion',
    ];

    protected $hidden = ['busqueda'];

    protected function casts(): array
    {
        return ['nivel_actual' => 'integer', 'fecha_resolucion' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'codigo';
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function prioridad(): BelongsTo
    {
        return $this->belongsTo(Prioridad::class);
    }

    public function estado(): BelongsTo
    {
        return $this->belongsTo(Estado::class);
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(Mensaje::class)->orderBy('created_at')->orderBy('id');
    }

    public function adjuntos(): HasMany
    {
        return $this->hasMany(Adjunto::class);
    }

    public function historial(): HasMany
    {
        return $this->hasMany(HistorialTicket::class)->orderBy('created_at')->orderBy('id');
    }

    public function escalamientos(): HasMany
    {
        return $this->hasMany(Escalamiento::class)->orderBy('created_at')->orderBy('id');
    }

    public function derivaciones(): HasMany
    {
        return $this->hasMany(Derivacion::class)->orderBy('fecha_solicitud')->orderBy('id');
    }

    public function derivacionesDocentes(): HasMany
    {
        return $this->hasMany(DerivacionDocente::class)->orderBy('created_at')->orderBy('id');
    }

    public function esPersonal(User $usuario): bool
    {
        return $usuario->can('tickets.supervisar') || $usuario->can('tickets.atender');
    }

    /**
     * Cada usuario ve sus propios tickets; el personal, los que tiene o tuvo asignados;
     * el Director (tickets.supervisar), todos.
     */
    public function puedeVer(User $usuario): bool
    {
        return $usuario->can('tickets.supervisar')
            || $this->usuario_id === $usuario->id
            || $this->responsable_id === $usuario->id
            || ($usuario->can('tickets.atender')
                && $this->historial()->getQuery()->where('responsable_id', $usuario->id)->exists());
    }

    public function scopeVisiblePara(Builder $query, User $usuario): Builder
    {
        if ($usuario->can('tickets.supervisar')) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($usuario) {
            $q->where('tickets.usuario_id', $usuario->id)->orWhere('tickets.responsable_id', $usuario->id);
            if ($usuario->can('tickets.atender')) {
                $q->orWhereExists(fn ($h) => $h->selectRaw('1')->from('historial_tickets')
                    ->whereColumn('historial_tickets.ticket_id', 'tickets.id')
                    ->where('historial_tickets.responsable_id', $usuario->id));
            }
        });
    }

    public function scopeNoFinales(Builder $query): Builder
    {
        return $query->whereIn('tickets.estado_id', Estado::idsNoFinales());
    }

    /**
     * Tickets en curso que superaron el plazo técnico de su nivel actual
     * (tiempo sin pausas según v_tramos_ticket; sin nivel cuenta como N1).
     */
    public function scopeVencidos(Builder $query): Builder
    {
        $limites = config('helpdesk.sla_horas');

        return $query->noFinales()->whereRaw(
            '(SELECT COALESCE(EXTRACT(EPOCH FROM SUM(t.duracion) FILTER (
                 WHERE t.cuenta_tiempo AND COALESCE(t.nivel, 1) = COALESCE(tickets.nivel_actual, 1))), 0)
               FROM v_tramos_ticket t WHERE t.ticket_id = tickets.id)
             > (CASE COALESCE(tickets.nivel_actual, 1) WHEN 1 THEN ?::int ELSE ?::int END) * 3600',
            [$limites[1], $limites[2]],
        );
    }
}
