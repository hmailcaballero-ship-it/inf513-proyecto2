<?php

namespace App\Http\Resources;

use App\Models\Adjunto;
use App\Models\Ticket;
use Illuminate\Http\Request;

/**
 * Detalle del ticket. El solicitante no ve notas internas, escalamientos, derivaciones
 * ni los detalles internos del historial; el personal ve todo.
 *
 * @mixin Ticket
 */
class TicketDetalleResource extends TicketResource
{
    public function toArray(Request $request): array
    {
        $personal = $this->resource->esPersonal($request->user());
        $adjunto = fn (Adjunto $a) => [
            'id' => $a->id, 'nombre_archivo' => $a->nombre_archivo, 'tipo' => $a->tipo, 'tamano' => $a->tamano,
        ];

        return [
            ...parent::toArray($request),
            'usuario' => [
                'id' => $this->usuario->id, 'name' => $this->usuario->name, 'email' => $this->usuario->email,
                'perfil' => $this->usuario->perfil?->nombre,
                'perfil_codigo' => $this->usuario->perfil?->codigo,
                'identificador_institucional' => $this->usuario->identificador_institucional,
            ],
            'adjuntos' => $this->adjuntos->whereNull('mensaje_id')->map($adjunto)->values(),
            'mensajes' => $this->mensajes
                ->filter(fn ($m) => $personal || $m->visibilidad === 'publica')
                ->map(fn ($m) => [
                    'id' => $m->id,
                    'contenido' => $m->contenido,
                    'visibilidad' => $m->visibilidad,
                    'remitente' => ['id' => $m->remitente->id, 'name' => $m->remitente->name, 'rol' => $m->remitente->rol()],
                    'adjuntos' => $m->adjuntos->map($adjunto)->values(),
                    'created_at' => $m->created_at->toIso8601String(),
                ])->values(),
            'historial' => $this->historial->map(fn ($h) => [
                'id' => $h->id,
                'accion' => $h->accion,
                'estado' => $h->estado->nombre,
                'nivel' => $h->nivel,
                'created_at' => $h->created_at->toIso8601String(),
                ...($personal ? [
                    'usuario' => $h->usuario?->name,
                    'responsable' => $h->responsable?->name,
                    'detalle' => $h->detalle,
                    'valor_anterior' => $h->valor_anterior,
                    'valor_nuevo' => $h->valor_nuevo,
                ] : []),
            ])->values(),
            'escalamientos' => $personal ? $this->escalamientos->map(fn ($e) => [
                'id' => $e->id, 'tipo' => $e->tipo,
                'origen' => $e->origen->name, 'destino' => $e->destino->name,
                'nivel_origen' => $e->nivel_origen, 'nivel_destino' => $e->nivel_destino,
                'diagnostico' => $e->diagnostico, 'acciones_realizadas' => $e->acciones_realizadas,
                'justificacion' => $e->justificacion, 'created_at' => $e->created_at->toIso8601String(),
            ])->values() : [],
            'derivaciones' => $personal ? $this->derivaciones->map(fn ($d) => [
                'id' => $d->id, 'tipo' => $d->tipo, 'decision' => $d->decision,
                'derivacion_anterior_id' => $d->derivacion_anterior_id,
                'unidad' => ['id' => $d->unidad->id, 'nombre' => $d->unidad->nombre],
                'solicitante' => $d->solicitante->name, 'director' => $d->director?->name,
                'informe' => $d->informe, 'justificacion' => $d->justificacion,
                'observacion' => $d->observacion, 'respuesta_externa' => $d->respuesta_externa,
                'fecha_solicitud' => $d->fecha_solicitud->toIso8601String(),
                'fecha_revision' => $d->fecha_revision?->toIso8601String(),
                'fecha_respuesta_externa' => $d->fecha_respuesta_externa?->toIso8601String(),
            ])->values() : [],
            // Derivaciones al docente: solo el personal (datos remitidos, envío y respuesta).
            'derivaciones_docentes' => $personal ? $this->derivacionesDocentes->map(fn ($d) => [
                'id' => $d->id, 'encargado' => $d->encargado->name, 'docente' => $d->docente?->name,
                'correo_docente' => $d->correo_docente, 'materia' => $d->materia,
                'registro_estudiante' => $d->registro_estudiante, 'asunto' => $d->asunto, 'detalle' => $d->detalle,
                'estado_envio' => $d->estado_envio, 'enviado_at' => $d->enviado_at?->toIso8601String(),
                'respuesta_docente' => $d->respuesta_docente, 'respondido_at' => $d->respondido_at?->toIso8601String(),
                'origen_respuesta' => $d->origen_respuesta,
                'created_at' => $d->created_at->toIso8601String(),
            ])->values() : [],
            'acciones' => $this->getAttribute('acciones') ?? [],
        ];
    }
}
