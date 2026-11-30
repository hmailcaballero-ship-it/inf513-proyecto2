<?php

namespace App\Services\Tickets;

use App\Models\ConversacionChatbot;
use App\Models\Derivacion;
use App\Models\DerivacionDocente;
use App\Models\Escalamiento;
use App\Models\Estado;
use App\Models\HistorialTicket;
use App\Models\Mensaje;
use App\Models\Prioridad;
use App\Models\Ticket;
use App\Models\UnidadExterna;
use App\Models\User;
use App\Services\Bitacora;
use App\Services\Ia\ClasificadorTickets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

/**
 * Lógica de negocio del ciclo de vida de un ticket (CU3, CU4 y CU5):
 *
 * 1. Auto-resolución: chatbot (AsistenteVirtual), sin ticket.
 * 2. Atención N1: registro, clasificación IA, prioridad y asignación automática a N1.
 * 3. Escalamiento N1 -> N2 con diagnóstico, acciones y justificación.
 * 4. Atención N2: devolver a N1, resolver o solicitar derivación.
 * 5. Derivación externa autorizada por el Director: técnica (A) o administrativa (B).
 * Además: derivación directa al docente de la materia (N1 o N2, por correo, sin aprobación).
 *
 * Cada transición bloquea el ticket, verifica que la acción esté disponible para el actor
 * en el estado actual y registra la foto posterior en historial_tickets.
 */
class FlujoTicket
{
    public function __construct(
        private readonly ClasificadorTickets $clasificador,
        private readonly AsignadorTickets $asignador,
        private readonly Notificador $notificador,
        private readonly AlmacenAdjuntos $adjuntos,
        private readonly EnviadorSolicitudDocente $enviador,
    ) {}

    /**
     * Acciones que el usuario puede ejecutar sobre el ticket en su estado actual.
     *
     * @return list<string>
     */
    public function acciones(User $usuario, Ticket $ticket): array
    {
        $estado = $ticket->estado->codigo;
        $esDueno = $ticket->usuario_id === $usuario->id;
        $esResponsable = $ticket->responsable_id === $usuario->id && $usuario->can('tickets.atender');
        $supervisor = $usuario->can('tickets.supervisar');
        $acciones = [];

        if (! $ticket->estado->es_final) {
            if ($esDueno || $esResponsable || $supervisor) {
                $acciones[] = 'responder';
            }
            if ($esResponsable || $supervisor) {
                array_push($acciones, 'nota_interna', 'clasificar');
            }
            if ($supervisor) {
                $acciones[] = 'reasignar';
            }
            if (($esDueno || $supervisor) && in_array($estado, [Estado::ABIERTO, Estado::EN_ATENCION], true)) {
                $acciones[] = 'cancelar';
            }
        }

        if ($esResponsable && $estado === Estado::EN_ATENCION) {
            $acciones[] = 'resolver';
            if ($ticket->nivel_actual === 1 && $usuario->can('tickets.escalar')) {
                $acciones[] = 'escalar';
            }
            if ($ticket->nivel_actual === 2 && $usuario->can('tickets.devolver')) {
                $acciones[] = 'devolver';
            }
            if ($ticket->nivel_actual === 2 && $usuario->can('tickets.derivar')) {
                $acciones[] = 'derivar';
            }
            // Derivación al docente: el responsable N1 o N2, sin aprobación del Director.
            $acciones[] = 'derivar_docente';
        }

        if ($esResponsable && $estado === Estado::ESPERA_EXTERNA) {
            // En espera del docente se registra su respuesta; si no, la de la unidad externa (tipo A, N2).
            if (DerivacionDocente::where('ticket_id', $ticket->id)->abiertas()->exists()) {
                $acciones[] = 'respuesta_docente';
            } elseif ($ticket->nivel_actual === 2) {
                $acciones[] = 'respuesta_externa';
            }
        }

        if ($estado === Estado::PENDIENTE_APROBACION && $usuario->can('derivaciones.revisar')) {
            $acciones[] = 'revisar_derivacion';
        }

        return $acciones;
    }

    // ---------------------------------------------------------------- CU3 + CU4

    /**
     * Registra el ticket, lo clasifica (IA), establece la prioridad y lo asigna a N1.
     *
     * @param  array{asunto: string, descripcion: string, categoria_id?: ?int}  $datos
     */
    public function crear(User $usuario, array $datos, array $archivos = [], ?ConversacionChatbot $conversacion = null): Ticket
    {
        $categoriaUsuario = $datos['categoria_id'] ?? null;
        // La llamada a la IA se hace fuera de la transacción para no retener bloqueos.
        $clasificacion = $this->clasificador->clasificar($datos['asunto'], $datos['descripcion'], $categoriaUsuario);

        return DB::transaction(function () use ($usuario, $datos, $archivos, $conversacion, $categoriaUsuario, $clasificacion) {
            $ticket = Ticket::create([
                'usuario_id' => $usuario->id,
                'asunto' => $datos['asunto'],
                'descripcion' => $datos['descripcion'],
                'categoria_id' => $categoriaUsuario,
                'estado_id' => Estado::idDe(Estado::ABIERTO),
            ]);
            $ticket->refresh();
            $this->registrar($ticket, $usuario, 'creado', nuevo: ['categoria_id' => $categoriaUsuario, 'origen' => $conversacion ? 'chatbot' : 'formulario']);
            $this->adjuntos->guardar($ticket, $usuario, $archivos);

            $ticket->update([
                'categoria_id' => $clasificacion['categoria_id'],
                'prioridad_id' => Prioridad::idDe($clasificacion['prioridad']),
            ]);
            $this->registrar($ticket, null, 'clasificado', nuevo: $clasificacion);

            $tecnico = $this->asignador->elegir('soporte_n1');
            if ($tecnico) {
                $ticket->update(['responsable_id' => $tecnico->id, 'nivel_actual' => 1, 'estado_id' => Estado::idDe(Estado::EN_ATENCION)]);
                $this->registrar($ticket, null, 'asignado', nuevo: ['responsable_id' => $tecnico->id, 'nivel' => 1, 'automatico' => true]);
                $this->notificador->notificar($tecnico, $ticket, 'ticket_asignado', "Se le asignó el ticket {$ticket->codigo}: {$ticket->asunto}");
            } else {
                $this->notificador->aDirectores($ticket, 'ticket_sin_asignar', "El ticket {$ticket->codigo} no tiene un técnico N1 activo disponible.");
            }

            $conversacion?->update([
                'usuario_id' => $usuario->id,
                'ticket_id' => $ticket->id,
                'resultado' => 'ticket_generado',
                'fecha_fin' => now(),
            ]);

            $this->notificador->notificar($usuario, $ticket, 'ticket_creado',
                "Registramos su ticket {$ticket->codigo}. Lo atenderá el equipo de soporte del DEDTE.", correo: true);

            return $ticket;
        });
    }

    public function clasificar(User $actor, Ticket $ticket, int $categoriaId, int $prioridadId): Ticket
    {
        return $this->ejecutar($actor, $ticket, 'clasificar', function (Ticket $t) use ($actor, $categoriaId, $prioridadId) {
            $cambios = ['categoria_id' => ['cambio_categoria', $categoriaId], 'prioridad_id' => ['cambio_prioridad', $prioridadId]];

            foreach ($cambios as $campo => [$accion, $valor]) {
                if ($t->{$campo} !== $valor) {
                    $anterior = $t->{$campo};
                    $t->update([$campo => $valor]);
                    $this->registrar($t, $actor, $accion, [$campo => $anterior], [$campo => $valor]);
                }
            }
        });
    }

    public function reasignar(User $actor, Ticket $ticket, User $responsable): Ticket
    {
        return $this->ejecutar($actor, $ticket, 'reasignar', function (Ticket $t) use ($actor, $responsable) {
            $nivel = $t->nivel_actual ?? 1;
            if (! $responsable->activo || ! $responsable->hasRole($this->asignador->rolDeNivel($nivel))) {
                throw new ConflictHttpException("El responsable debe ser un técnico activo de Soporte N{$nivel}.");
            }

            $anterior = $t->responsable_id;
            $t->update([
                'responsable_id' => $responsable->id,
                'nivel_actual' => $nivel,
                'estado_id' => $t->estado->codigo === Estado::ABIERTO ? Estado::idDe(Estado::EN_ATENCION) : $t->estado_id,
            ]);
            $this->registrar($t, $actor, 'asignado', ['responsable_id' => $anterior], ['responsable_id' => $responsable->id, 'nivel' => $nivel]);
            $this->notificador->notificar($responsable, $t, 'ticket_asignado', "El Director le asignó el ticket {$t->codigo}.");
            if ($anterior && $anterior !== $responsable->id) {
                $this->notificador->notificar($anterior, $t, 'ticket_reasignado', "El ticket {$t->codigo} fue reasignado a otro técnico.");
            }
        });
    }

    // ---------------------------------------------------------------- CU5

    public function responder(User $actor, Ticket $ticket, string $contenido, string $visibilidad, array $archivos = []): Mensaje
    {
        $accion = $visibilidad === 'interna' ? 'nota_interna' : 'responder';
        $mensaje = null;

        $this->ejecutar($actor, $ticket, $accion, function (Ticket $t) use ($actor, $contenido, $visibilidad, $archivos, &$mensaje) {
            $mensaje = Mensaje::create(['ticket_id' => $t->id, 'remitente_id' => $actor->id, 'contenido' => $contenido, 'visibilidad' => $visibilidad]);
            $this->adjuntos->guardar($t, $actor, $archivos, $mensaje->id);
            $t->touch();

            if ($actor->id === $t->usuario_id) {
                $t->responsable_id
                    ? $this->notificador->notificar($t->responsable_id, $t, 'mensaje_nuevo', "El solicitante respondió en el ticket {$t->codigo}.")
                    : $this->notificador->aDirectores($t, 'mensaje_nuevo', "El solicitante respondió en el ticket {$t->codigo}.");
            } elseif ($visibilidad === 'publica') {
                $this->notificador->notificar($t->usuario_id, $t, 'mensaje_nuevo', "Tiene una nueva respuesta del soporte en su ticket {$t->codigo}.", correo: true);
            } elseif ($t->responsable_id && $t->responsable_id !== $actor->id) {
                $this->notificador->notificar($t->responsable_id, $t, 'nota_interna', "Hay una nota interna nueva en el ticket {$t->codigo}.");
            }
        });

        /** @var Mensaje $mensaje asignado dentro de la transacción */
        return $mensaje;
    }

    public function escalar(User $actor, Ticket $ticket, array $datos): Ticket
    {
        return $this->ejecutar($actor, $ticket, 'escalar', function (Ticket $t) use ($actor, $datos) {
            $destino = $this->asignador->elegir('soporte_n2')
                ?? throw new ConflictHttpException('No hay personal de Soporte N2 activo para recibir el escalamiento.');

            Escalamiento::create([
                'ticket_id' => $t->id, 'tipo' => 'escalamiento',
                'origen_id' => $actor->id, 'destino_id' => $destino->id, 'nivel_origen' => 1, 'nivel_destino' => 2,
                'diagnostico' => $datos['diagnostico'], 'acciones_realizadas' => $datos['acciones_realizadas'],
                'justificacion' => $datos['justificacion'],
            ]);
            $t->update(['responsable_id' => $destino->id, 'nivel_actual' => 2]);
            $this->registrar($t, $actor, 'escalado', ['nivel' => 1, 'responsable_id' => $actor->id], ['nivel' => 2, 'responsable_id' => $destino->id], $datos['justificacion']);

            $this->notificador->notificar($destino, $t, 'ticket_escalado', "Se le escaló el ticket {$t->codigo} desde Soporte N1.");
            $this->notificador->notificar($t->usuario_id, $t, 'ticket_escalado', "Su ticket {$t->codigo} pasó a Soporte N2 (encargado de plataforma).");
        });
    }

    public function devolver(User $actor, Ticket $ticket, string $justificacion): Ticket
    {
        return $this->ejecutar($actor, $ticket, 'devolver', function (Ticket $t) use ($actor, $justificacion) {
            // Vuelve al técnico N1 que escaló, si sigue activo; si no, al N1 con menos carga.
            $ultimo = Escalamiento::where('ticket_id', $t->id)->where('tipo', 'escalamiento')->latest('id')->first();
            $destino = $ultimo?->origen()->where('activo', true)->first();
            if (! $destino?->hasRole('soporte_n1')) {
                $destino = $this->asignador->elegir('soporte_n1')
                    ?? throw new ConflictHttpException('No hay personal de Soporte N1 activo para recibir la devolución.');
            }

            Escalamiento::create([
                'ticket_id' => $t->id, 'tipo' => 'devolucion',
                'origen_id' => $actor->id, 'destino_id' => $destino->id, 'nivel_origen' => 2, 'nivel_destino' => 1,
                'justificacion' => $justificacion,
            ]);
            $t->update(['responsable_id' => $destino->id, 'nivel_actual' => 1]);
            $this->registrar($t, $actor, 'devuelto', ['nivel' => 2, 'responsable_id' => $actor->id], ['nivel' => 1, 'responsable_id' => $destino->id], $justificacion);

            $this->notificador->notificar($destino, $t, 'ticket_devuelto', "Soporte N2 le devolvió el ticket {$t->codigo}: {$justificacion}");
        });
    }

    public function resolver(User $actor, Ticket $ticket, string $solucion): Ticket
    {
        return $this->ejecutar($actor, $ticket, 'resolver', function (Ticket $t) use ($actor, $solucion) {
            Mensaje::create(['ticket_id' => $t->id, 'remitente_id' => $actor->id, 'contenido' => $solucion, 'visibilidad' => 'publica']);
            $this->marcarResuelto($t, $actor);
        });
    }

    public function cancelar(User $actor, Ticket $ticket, string $motivo): Ticket
    {
        return $this->ejecutar($actor, $ticket, 'cancelar', function (Ticket $t) use ($actor, $motivo) {
            $t->update(['estado_id' => Estado::idDe(Estado::CANCELADO)]);
            $this->registrar($t, $actor, 'cancelado', detalle: $motivo);

            if ($t->responsable_id && $t->responsable_id !== $actor->id) {
                $this->notificador->notificar($t->responsable_id, $t, 'ticket_cancelado', "El ticket {$t->codigo} fue cancelado: {$motivo}");
            }
            if ($t->usuario_id !== $actor->id) {
                $this->notificador->notificar($t->usuario_id, $t, 'ticket_cancelado', "Su ticket {$t->codigo} fue cancelado: {$motivo}", correo: true);
            }
        });
    }

    // ---------------------------------------------------------------- Derivación externa

    public function solicitarDerivacion(User $actor, Ticket $ticket, array $datos): Ticket
    {
        return $this->ejecutar($actor, $ticket, 'derivar', function (Ticket $t) use ($actor, $datos) {
            if (! UnidadExterna::activas()->whereKey($datos['unidad_id'])->exists()) {
                throw new ConflictHttpException('La unidad seleccionada no está activa.');
            }

            $anterior = $datos['derivacion_anterior_id'] ?? null;
            if ($anterior !== null) {
                $observada = Derivacion::where('ticket_id', $t->id)->whereKey($anterior)->where('decision', 'observada')->exists();
                $corregida = Derivacion::where('derivacion_anterior_id', $anterior)->exists();
                if (! $observada || $corregida) {
                    throw new ConflictHttpException('Solo se puede corregir una derivación observada de este ticket que aún no fue corregida.');
                }
            }

            $derivacion = Derivacion::create([
                'ticket_id' => $t->id, 'derivacion_anterior_id' => $anterior, 'solicitante_id' => $actor->id,
                'unidad_id' => $datos['unidad_id'], 'tipo' => $datos['tipo'],
                'informe' => $datos['informe'], 'justificacion' => $datos['justificacion'],
                // Misma precisión que fecha_revision (derivaciones_fechas_ck compara ambas).
                'fecha_solicitud' => now(),
            ]);
            $t->update(['estado_id' => Estado::idDe(Estado::PENDIENTE_APROBACION)]);
            $this->registrar($t, $actor, 'derivacion_solicitada', nuevo: ['derivacion_id' => $derivacion->id, 'unidad_id' => $derivacion->unidad_id, 'tipo' => $derivacion->tipo], detalle: $datos['justificacion']);

            $this->notificador->aDirectores($t, 'derivacion_pendiente', "Soporte N2 solicita derivar el ticket {$t->codigo}. Requiere su autorización.");
        });
    }

    /**
     * El Director aprueba, observa o rechaza la derivación pendiente.
     *
     * @param  array{decision: string, observacion?: ?string}  $datos
     */
    public function revisarDerivacion(User $actor, Ticket $ticket, array $datos): Ticket
    {
        return $this->ejecutar($actor, $ticket, 'revisar_derivacion', function (Ticket $t) use ($actor, $datos) {
            $derivacion = Derivacion::where('ticket_id', $t->id)->where('decision', 'pendiente')->with('unidad')->firstOrFail();
            $observacion = $datos['observacion'] ?? null;

            $derivacion->update([
                'decision' => $datos['decision'], 'observacion' => $observacion,
                'director_id' => $actor->id, 'fecha_revision' => now(),
            ]);

            $unidad = $derivacion->unidad;
            $nuevoEstado = match (true) {
                $datos['decision'] !== 'aprobada' => Estado::EN_ATENCION,
                $derivacion->tipo === Derivacion::TECNICA => Estado::ESPERA_EXTERNA,
                default => Estado::RESUELTO,
            };
            $t->update(['estado_id' => Estado::idDe($nuevoEstado)]);
            $this->registrar($t, $actor, 'derivacion_revisada', nuevo: ['derivacion_id' => $derivacion->id, 'decision' => $datos['decision']], detalle: $observacion);

            $etiqueta = ['aprobada' => 'aprobó', 'observada' => 'observó', 'rechazada' => 'rechazó'][$datos['decision']];
            $this->notificador->notificar($derivacion->solicitante_id, $t, 'derivacion_revisada', "El Director {$etiqueta} la derivación del ticket {$t->codigo}.");

            if ($nuevoEstado === Estado::ESPERA_EXTERNA) {
                $this->notificador->notificar($t->usuario_id, $t, 'ticket_derivado',
                    "Su ticket {$t->codigo} fue derivado a {$unidad->nombre}. Le informaremos cuando tengamos la respuesta.", correo: true);
            }

            if ($nuevoEstado === Estado::RESUELTO) {
                // Derivación administrativa: se orienta al usuario hacia la unidad y se resuelve.
                $orientacion = collect([
                    "Su solicitud corresponde a {$unidad->nombre}.",
                    $unidad->ubicacion ? "Ubicación: {$unidad->ubicacion}." : null,
                    $unidad->contacto ? "Contacto: {$unidad->contacto}." : null,
                    $observacion,
                ])->filter()->implode("\n");
                Mensaje::create(['ticket_id' => $t->id, 'remitente_id' => $actor->id, 'contenido' => $orientacion, 'visibilidad' => 'publica']);
                $this->marcarResuelto($t, $actor);
            }
        });
    }

    public function registrarRespuestaExterna(User $actor, Ticket $ticket, string $respuesta): Ticket
    {
        return $this->ejecutar($actor, $ticket, 'respuesta_externa', function (Ticket $t) use ($actor, $respuesta) {
            $derivacion = Derivacion::where('ticket_id', $t->id)->abiertas()->where('decision', 'aprobada')->firstOrFail();
            $derivacion->update(['respuesta_externa' => $respuesta, 'fecha_respuesta_externa' => now()]);

            // El plazo técnico se reanuda: N2 comunica la solución y resuelve el ticket.
            $t->update(['estado_id' => Estado::idDe(Estado::EN_ATENCION)]);
            $this->registrar($t, $actor, 'respuesta_externa', nuevo: ['derivacion_id' => $derivacion->id], detalle: $respuesta);
        });
    }

    // ---------------------------------------------------------------- Derivación a docente

    /**
     * Envía la solicitud al correo del docente con el ticket bloqueado (evita envíos duplicados).
     * Cada intento queda registrado. Solo si el servidor SMTP acepta el correo, el ticket pasa a
     * espera de respuesta externa (el plazo técnico se pausa); se conservan código, responsable,
     * nivel y conversación. Si el envío falla, el ticket sigue en atención y se puede reintentar.
     *
     * @param  array{docente_id: ?int, correo_docente: string, registro_estudiante: ?string, materia: string, detalle: string}  $datos
     */
    public function derivarADocente(User $actor, Ticket $ticket, array $datos): DerivacionDocente
    {
        $intento = null;
        $enviado = false;

        $this->ejecutar($actor, $ticket, 'derivar_docente', function (Ticket $t) use ($actor, $datos, &$intento, &$enviado) {
            if (DerivacionDocente::where('ticket_id', $t->id)->abiertas()->exists()) {
                throw new ConflictHttpException('El ticket ya tiene una derivación al docente pendiente de respuesta.');
            }

            // Se registra como fallido hasta que el servidor de correo acepte el envío.
            $intento = DerivacionDocente::create([
                'ticket_id' => $t->id,
                'encargado_id' => $actor->id,
                'docente_id' => $datos['docente_id'],
                'registro_estudiante' => $datos['registro_estudiante'],
                'materia' => $datos['materia'],
                'correo_docente' => $datos['correo_docente'],
                'asunto' => $t->asunto,
                'detalle' => $datos['detalle'],
                'estado_envio' => DerivacionDocente::FALLIDO,
                // Message-ID del correo: las respuestas lo citan y permiten reconocerlas (Gmail API).
                'referencia_correo' => DerivacionDocente::nuevaReferencia(),
            ]);
            $recurso = "tickets/{$t->codigo}";

            try {
                $this->enviador->enviar($intento, $t->load('usuario'), $actor);
            } catch (Throwable $e) {
                Log::warning('Derivación a docente: no se pudo enviar el correo', ['ticket' => $t->codigo, 'error' => $e->getMessage()]);
                Bitacora::registrar('derivacion_docente', 'fallo', $actor, recurso: $recurso, detalle: ['derivacion_docente_id' => $intento->id]);

                return;
            }

            $enviado = true;
            $intento->update(['estado_envio' => DerivacionDocente::ENVIADO, 'enviado_at' => now()]);
            $t->update(['estado_id' => Estado::idDe(Estado::ESPERA_EXTERNA)]);
            $this->registrar($t, $actor, 'cambio_estado', ['estado' => Estado::EN_ATENCION],
                ['estado' => Estado::ESPERA_EXTERNA, 'derivacion_docente_id' => $intento->id],
                "Derivado al docente de {$intento->materia} ({$intento->correo_docente}) para su intervención.");
            Bitacora::registrar('derivacion_docente', 'exito', $actor, recurso: $recurso, detalle: ['derivacion_docente_id' => $intento->id]);

            $this->notificador->notificar($t->usuario_id, $t, 'ticket_derivado_docente',
                "Su ticket {$t->codigo} fue enviado al docente de la materia {$intento->materia} para su revisión. Le informaremos cuando tengamos su respuesta.", correo: true);
        });

        if (! $enviado) {
            throw new ServiceUnavailableHttpException(null, 'No se pudo enviar el correo al docente. El ticket sigue en atención; puede intentarlo de nuevo.');
        }

        /** @var DerivacionDocente $intento creado dentro de la transacción */
        return $intento->refresh();
    }

    /** El encargado registra la respuesta del docente y reanuda la atención (y el plazo técnico). */
    public function registrarRespuestaDocente(User $actor, Ticket $ticket, string $respuesta): Ticket
    {
        return $this->ejecutar($actor, $ticket, 'respuesta_docente', function (Ticket $t) use ($actor, $respuesta) {
            $derivacion = DerivacionDocente::where('ticket_id', $t->id)->abiertas()->lockForUpdate()->firstOrFail();
            $this->aplicarRespuestaDocente($t, $derivacion, $respuesta, $actor, DerivacionDocente::ORIGEN_MANUAL);
        });
    }

    /**
     * Respuesta del docente recibida en el buzón del sistema (Gmail API). La registra el sistema
     * (sin actor), notifica al responsable y reanuda la atención; el ticket no se resuelve.
     * Devuelve false si ya no corresponde: respuesta registrada (a mano o por otro proceso),
     * correo ya procesado o ticket fuera de la espera.
     */
    public function registrarRespuestaDocenteRecibida(DerivacionDocente $derivacion, string $respuesta, string $gmailId): bool
    {
        return DB::transaction(function () use ($derivacion, $respuesta, $gmailId) {
            $t = Ticket::whereKey($derivacion->ticket_id)->lockForUpdate()->firstOrFail()->load('estado');
            $abierta = DerivacionDocente::whereKey($derivacion->id)->abiertas()->lockForUpdate()->first();

            if (! $abierta || $t->estado->codigo !== Estado::ESPERA_EXTERNA
                || DerivacionDocente::where('gmail_mensaje_id', $gmailId)->exists()) {
                return false;
            }

            $this->aplicarRespuestaDocente($t, $abierta, $respuesta, null, DerivacionDocente::ORIGEN_GMAIL, $gmailId);
            $this->notificador->notificar($t->responsable_id, $t, 'respuesta_docente',
                "El docente de {$abierta->materia} respondió por correo al ticket {$t->codigo}. La atención se reanudó: revise la respuesta en Seguimiento.");

            return true;
        });
    }

    // ---------------------------------------------------------------- Internos

    /** Núcleo común del registro manual y del automático. */
    private function aplicarRespuestaDocente(Ticket $t, DerivacionDocente $derivacion, string $respuesta, ?User $actor, string $origen, ?string $gmailId = null): void
    {
        $derivacion->update([
            'respuesta_docente' => $respuesta,
            'respondido_at' => now(),
            'origen_respuesta' => $origen,
            'gmail_mensaje_id' => $gmailId,
        ]);

        $t->update(['estado_id' => Estado::idDe(Estado::EN_ATENCION)]);
        $recibida = $origen === DerivacionDocente::ORIGEN_GMAIL;
        $this->registrar($t, $actor, 'respuesta_externa',
            nuevo: ['derivacion_docente_id' => $derivacion->id, 'origen' => $origen],
            detalle: $recibida
                ? "Respuesta del docente recibida por correo ({$derivacion->correo_docente}): {$respuesta}"
                : "Respuesta del docente: {$respuesta}");
        Bitacora::registrar('respuesta_docente', 'exito', $actor,
            identificador: $recibida ? $derivacion->correo_docente : null,
            recurso: "tickets/{$t->codigo}",
            detalle: ['derivacion_docente_id' => $derivacion->id, 'origen' => $origen]);
    }

    private function marcarResuelto(Ticket $t, User $actor): void
    {
        $t->update(['estado_id' => Estado::idDe(Estado::RESUELTO), 'fecha_resolucion' => now()]);
        $this->registrar($t, $actor, 'resuelto');
        $this->notificador->notificar($t->usuario_id, $t, 'ticket_resuelto',
            "Su ticket {$t->codigo} fue resuelto. Puede revisar la solución en el sistema.", correo: true);
    }

    /**
     * Ejecuta una transición con el ticket bloqueado, si la acción está disponible.
     */
    private function ejecutar(User $actor, Ticket $ticket, string $accion, callable $cambio): Ticket
    {
        return DB::transaction(function () use ($actor, $ticket, $accion, $cambio) {
            $bloqueado = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail()->load('estado');

            if (! in_array($accion, $this->acciones($actor, $bloqueado), true)) {
                throw new ConflictHttpException('Esta acción no está disponible para el ticket en su estado actual.');
            }

            $cambio($bloqueado);

            return $bloqueado->refresh();
        });
    }

    private function registrar(Ticket $ticket, ?User $actor, string $accion, ?array $anterior = null, ?array $nuevo = null, ?string $detalle = null): void
    {
        HistorialTicket::create([
            'ticket_id' => $ticket->id,
            'usuario_id' => $actor?->id,
            'accion' => $accion,
            'estado_id' => $ticket->estado_id,
            'nivel' => $ticket->nivel_actual,
            'responsable_id' => $ticket->responsable_id,
            'valor_anterior' => $anterior,
            'valor_nuevo' => $nuevo,
            'detalle' => $detalle,
        ]);
    }
}
