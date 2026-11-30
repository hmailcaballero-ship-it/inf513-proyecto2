<?php

namespace App\Http\Controllers;

use App\Http\Resources\TicketDetalleResource;
use App\Models\Derivacion;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\AlmacenAdjuntos;
use App\Support\IdentificadorInstitucional;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * CU4 (clasificar, asignar, prioridad) y CU5 (mensajes y estados). Cada acción devuelve el
 * detalle actualizado; FlujoTicket valida que esté disponible para el actor en el estado actual.
 */
class AccionTicketController extends TicketController
{
    public function mensaje(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $this->exigirAcceso($request, $ticket);
        $datos = $request->validate([
            'contenido' => ['required', 'string', 'min:2', 'max:5000'],
            'visibilidad' => ['required', Rule::in(['publica', 'interna'])],
            ...AlmacenAdjuntos::reglas(),
        ]);

        $this->flujo->responder($request->user(), $ticket, trim($datos['contenido']), $datos['visibilidad'], $request->file('adjuntos', []));

        return $this->detalle($request, $ticket);
    }

    public function clasificar(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $this->exigirAcceso($request, $ticket);
        $datos = $request->validate([
            'categoria_id' => ['required', 'integer', Rule::exists('categorias', 'id')->where('activo', true)],
            'prioridad_id' => ['required', 'integer', Rule::exists('prioridades', 'id')],
        ]);

        $this->flujo->clasificar($request->user(), $ticket, (int) $datos['categoria_id'], (int) $datos['prioridad_id']);

        return $this->detalle($request, $ticket);
    }

    public function reasignar(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $datos = $request->validate(['responsable_id' => ['required', 'integer', Rule::exists('users', 'id')]]);

        $this->flujo->reasignar($request->user(), $ticket, User::findOrFail($datos['responsable_id']));

        return $this->detalle($request, $ticket);
    }

    public function escalar(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $this->exigirAcceso($request, $ticket);
        $datos = $request->validate([
            'diagnostico' => ['required', 'string', 'min:10', 'max:5000'],
            'acciones_realizadas' => ['required', 'string', 'min:10', 'max:5000'],
            'justificacion' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $this->flujo->escalar($request->user(), $ticket, array_map('trim', $datos));

        return $this->detalle($request, $ticket);
    }

    public function devolver(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $this->exigirAcceso($request, $ticket);
        $datos = $request->validate(['justificacion' => ['required', 'string', 'min:10', 'max:2000']]);

        $this->flujo->devolver($request->user(), $ticket, trim($datos['justificacion']));

        return $this->detalle($request, $ticket);
    }

    public function resolver(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $this->exigirAcceso($request, $ticket);
        $datos = $request->validate(['solucion' => ['required', 'string', 'min:10', 'max:5000']]);

        $this->flujo->resolver($request->user(), $ticket, trim($datos['solucion']));

        return $this->detalle($request, $ticket);
    }

    public function cancelar(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $this->exigirAcceso($request, $ticket);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:1000']]);

        $this->flujo->cancelar($request->user(), $ticket, trim($datos['motivo']));

        return $this->detalle($request, $ticket);
    }

    public function derivar(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $this->exigirAcceso($request, $ticket);
        $datos = $request->validate([
            'unidad_id' => ['required', 'integer', Rule::exists('unidades_externas', 'id')],
            'tipo' => ['required', Rule::in([Derivacion::TECNICA, Derivacion::ADMINISTRATIVA])],
            'informe' => ['required', 'string', 'min:20', 'max:5000'],
            'justificacion' => ['required', 'string', 'min:10', 'max:2000'],
            'derivacion_anterior_id' => ['nullable', 'integer'],
        ]);

        $this->flujo->solicitarDerivacion($request->user(), $ticket, $datos);

        return $this->detalle($request, $ticket);
    }

    public function revisarDerivacion(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $datos = $request->validate([
            'decision' => ['required', Rule::in(['aprobada', 'observada', 'rechazada'])],
            'observacion' => ['nullable', 'required_unless:decision,aprobada', 'string', 'min:5', 'max:2000'],
        ]);

        $this->flujo->revisarDerivacion($request->user(), $ticket, $datos);

        return $this->detalle($request, $ticket);
    }

    public function respuestaExterna(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $this->exigirAcceso($request, $ticket);
        $datos = $request->validate(['respuesta' => ['required', 'string', 'min:5', 'max:5000']]);

        $this->flujo->registrarRespuestaExterna($request->user(), $ticket, trim($datos['respuesta']));

        return $this->detalle($request, $ticket);
    }

    /**
     * Derivación al docente. Los datos del encargado, del estudiante y el asunto salen del
     * ticket y de la sesión; el encargado completa la materia, el detalle y el destinatario.
     */
    public function derivarDocente(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $this->exigirAcceso($request, $ticket);
        $request->merge(array_filter([
            'correo_docente' => $request->filled('correo_docente') ? mb_strtolower(trim((string) $request->input('correo_docente'))) : null,
            'registro_estudiante' => IdentificadorInstitucional::normalizar($request->input('registro_estudiante')),
            'materia' => trim((string) $request->input('materia')),
            'detalle' => trim((string) $request->input('detalle')),
        ], fn ($v) => $v !== null));

        $datos = $request->validate([
            'docente_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('activo', true)],
            'correo_docente' => ['required_without:docente_id', 'nullable', 'string', 'email:rfc', 'max:254'],
            'registro_estudiante' => ['nullable', 'string', 'max:'.IdentificadorInstitucional::MAX],
            'materia' => ['required', 'string', 'min:2', 'max:150'],
            'detalle' => ['required', 'string', 'min:10', 'max:5000'],
            'confirmar_destinatario' => ['accepted'],
        ], [
            'correo_docente.required_without' => 'Seleccione un docente registrado o ingrese el correo del docente.',
            'confirmar_destinatario.accepted' => 'Confirme que el correo corresponde al docente de la materia.',
        ]);

        // Docente registrado: su correo se toma de la cuenta (no del formulario).
        $docente = null;
        if (! empty($datos['docente_id'])) {
            $docente = User::with('perfil')->find($datos['docente_id']);
            if (! $docente->hasRole('usuario') || $docente->perfil?->codigo !== 'docente') {
                throw ValidationException::withMessages(['docente_id' => 'El usuario seleccionado no tiene perfil docente.']);
            }
        }

        // Registro universitario: el del formulario o, si es universitario, el que declaró el solicitante.
        $solicitante = $ticket->usuario()->with('perfil')->first();
        $registro = $datos['registro_estudiante']
            ?? ($solicitante->perfil?->codigo === 'universitario' ? $solicitante->identificador_institucional : null);

        $this->flujo->derivarADocente($request->user(), $ticket, [
            'docente_id' => $docente?->id,
            'correo_docente' => $docente ? mb_strtolower($docente->email) : $datos['correo_docente'],
            'registro_estudiante' => $registro,
            'materia' => $datos['materia'],
            'detalle' => $datos['detalle'],
        ]);

        return $this->detalle($request, $ticket);
    }

    public function respuestaDocente(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $this->exigirAcceso($request, $ticket);
        $datos = $request->validate(['respuesta' => ['required', 'string', 'min:5', 'max:5000']]);

        $this->flujo->registrarRespuestaDocente($request->user(), $ticket, trim($datos['respuesta']));

        return $this->detalle($request, $ticket);
    }

    private function exigirAcceso(Request $request, Ticket $ticket): void
    {
        if (! $ticket->puedeVer($request->user())) {
            throw new AccessDeniedHttpException;
        }
    }
}
