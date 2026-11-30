<?php

namespace App\Http\Controllers;

use App\Http\Resources\TicketDetalleResource;
use App\Http\Resources\TicketResource;
use App\Models\ConversacionChatbot;
use App\Models\Estado;
use App\Models\Prioridad;
use App\Models\Ticket;
use App\Services\Tickets\AlmacenAdjuntos;
use App\Services\Tickets\FlujoTicket;
use App\Services\Tickets\PlazoTickets;
use App\Support\TextoBusqueda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * CU3 (registro), CU6 (consulta, filtros e histórico) y detalle de tickets.
 */
class TicketController extends Controller
{
    public function __construct(
        protected readonly FlujoTicket $flujo,
        protected readonly PlazoTickets $plazos,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $estados = Estado::pluck('codigo')->push('en_curso')->all();
        $f = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::in($estados)],
            'prioridad' => ['nullable', Rule::in(['alta', 'media', 'baja'])],
            'categoria_id' => ['nullable', 'integer'],
            'nivel' => ['nullable', Rule::in(['1', '2'])],
            'responsable_id' => ['nullable', 'integer'],
            'asignados' => ['nullable', 'boolean'],
            'vencidos' => ['nullable', 'boolean'],
            'sin_asignar' => ['nullable', 'boolean'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'orden' => ['nullable', Rule::in(['recientes', 'antiguos', 'prioridad'])],
        ]);
        $usuario = $request->user();

        $consulta = Ticket::visiblePara($usuario)
            ->with(['estado', 'prioridad', 'categoria', 'usuario:id,name,email', 'responsable:id,name'])
            ->when($f['buscar'] ?? null, function ($q, string $texto) {
                $tsquery = TextoBusqueda::tsquery($texto);
                $q->where(fn ($q) => $q->whereRaw('lower(tickets.codigo) LIKE ?', [TextoBusqueda::like($texto)])
                    ->when($tsquery, fn ($q) => $q->orWhereRaw("tickets.busqueda @@ to_tsquery('spanish', ?)", [$tsquery])));
            })
            ->when($f['estado'] ?? null, fn ($q, $estado) => $estado === 'en_curso'
                ? $q->noFinales()
                : $q->where('tickets.estado_id', Estado::idDe($estado)))
            ->when($f['prioridad'] ?? null, fn ($q, $p) => $q->where('tickets.prioridad_id', Prioridad::idDe($p)))
            ->when($f['categoria_id'] ?? null, fn ($q, $c) => $q->where('tickets.categoria_id', $c))
            ->when($f['nivel'] ?? null, fn ($q, $n) => $q->where('tickets.nivel_actual', $n))
            ->when(($f['responsable_id'] ?? null) && $usuario->can('tickets.supervisar'), fn ($q) => $q->where('tickets.responsable_id', $f['responsable_id']))
            ->when($request->boolean('asignados'), fn ($q) => $q->where('tickets.responsable_id', $usuario->id))
            ->when($request->boolean('vencidos'), fn ($q) => $q->vencidos())
            // Sobre visiblePara: cada rol solo obtiene los tickets sin responsable que ya puede ver.
            ->when($request->boolean('sin_asignar'), fn ($q) => $q->whereNull('tickets.responsable_id'))
            ->when($f['desde'] ?? null, fn ($q, $d) => $q->whereDate('tickets.created_at', '>=', $d))
            ->when($f['hasta'] ?? null, fn ($q, $h) => $q->whereDate('tickets.created_at', '<=', $h));

        match ($f['orden'] ?? 'recientes') {
            'antiguos' => $consulta->orderBy('tickets.created_at')->orderBy('tickets.id'),
            'prioridad' => $consulta->orderByRaw('(SELECT orden FROM prioridades WHERE prioridades.id = tickets.prioridad_id) NULLS LAST')
                ->orderBy('tickets.created_at'),
            default => $consulta->orderByDesc('tickets.created_at')->orderByDesc('tickets.id'),
        };

        $pagina = $consulta->paginate(15)->withQueryString();
        $plazos = $this->plazos->calcular($pagina->getCollection());
        $pagina->getCollection()->each(fn (Ticket $t) => $t->setAttribute('plazo', $plazos[$t->id]));

        return TicketResource::collection($pagina);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'asunto' => ['required', 'string', 'min:5', 'max:200'],
            'descripcion' => ['required', 'string', 'min:10', 'max:5000'],
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')->where('activo', true)],
            'conversacion_id' => ['nullable', 'integer'],
            ...AlmacenAdjuntos::reglas(),
        ]);

        $conversacion = null;
        if (! empty($datos['conversacion_id'])) {
            $conversacion = ConversacionChatbot::whereKey($datos['conversacion_id'])
                ->where('resultado', 'en_curso')
                ->where(fn ($q) => $q->whereNull('usuario_id')->orWhere('usuario_id', $request->user()->id))
                ->first();
            if (! $conversacion || (int) $request->session()->get('chatbot_conversacion_id') !== $conversacion->id) {
                throw ValidationException::withMessages(['conversacion_id' => 'La conversación del asistente ya no está disponible.']);
            }
            $request->session()->forget('chatbot_conversacion_id');
        }

        $ticket = $this->flujo->crear(
            $request->user(),
            ['asunto' => trim($datos['asunto']), 'descripcion' => trim($datos['descripcion']), 'categoria_id' => $datos['categoria_id'] ?? null],
            $request->file('adjuntos', []),
            $conversacion,
        );

        return $this->detalle($request, $ticket)->response()->setStatusCode(201);
    }

    public function show(Request $request, Ticket $ticket): TicketDetalleResource
    {
        return $this->detalle($request, $ticket);
    }

    protected function detalle(Request $request, Ticket $ticket): TicketDetalleResource
    {
        $usuario = $request->user();
        if (! $ticket->puedeVer($usuario)) {
            throw new AccessDeniedHttpException;
        }

        // refresh(): tras una acción, el modelo de la ruta conserva los valores anteriores.
        $ticket->refresh()->load([
            'estado', 'prioridad', 'categoria', 'usuario.perfil', 'responsable:id,name', 'adjuntos',
            'mensajes.remitente.roles', 'mensajes.adjuntos', 'historial.estado', 'historial.usuario:id,name',
            'historial.responsable:id,name', 'escalamientos.origen:id,name', 'escalamientos.destino:id,name',
            'derivaciones.unidad', 'derivaciones.solicitante:id,name', 'derivaciones.director:id,name',
            'derivacionesDocentes.encargado:id,name', 'derivacionesDocentes.docente:id,name',
        ]);
        $ticket->setAttribute('plazo', $this->plazos->deTicket($ticket));
        $ticket->setAttribute('acciones', $this->flujo->acciones($usuario, $ticket));

        return new TicketDetalleResource($ticket);
    }
}
