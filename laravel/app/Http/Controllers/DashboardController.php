<?php

namespace App\Http\Controllers;

use App\Http\Resources\TicketResource;
use App\Models\Derivacion;
use App\Models\Estado;
use App\Models\Notificacion;
use App\Models\PreguntaFrecuente;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\PlazoTickets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * CU2: dashboard según el rol, con datos reales. El rol Usuario recibe además
 * contenido de la base de conocimiento adaptado a su perfil.
 */
class DashboardController extends Controller
{
    public function __construct(private readonly PlazoTickets $plazos) {}

    public function show(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $rol = $usuario->rol();

        $datos = match (true) {
            $usuario->can('tickets.supervisar') => $this->director(),
            $usuario->can('tickets.atender') => $this->soporte($usuario),
            default => $this->usuario($usuario),
        };

        return response()->json([
            'rol' => $rol,
            'notificaciones_no_leidas' => Notificacion::where('usuario_id', $usuario->id)->whereNull('fecha_lectura')->count(),
            ...$datos,
        ]);
    }

    private function usuario(User $usuario): array
    {
        $propios = Ticket::where('usuario_id', $usuario->id);

        // FAQ del perfil: las más consultadas en el chatbot primero.
        $faqs = PreguntaFrecuente::activas()->paraPerfil($usuario->perfil_id)
            ->withCount(['usosChatbot as usos'])
            ->orderByDesc('usos')->orderByDesc('updated_at')
            ->limit(5)->get(['id', 'pregunta']);

        return [
            'perfil' => $usuario->perfil?->only(['codigo', 'nombre']),
            'resumen' => [
                'en_curso' => (clone $propios)->noFinales()->count(),
                'resueltos' => (clone $propios)->where('estado_id', Estado::idDe(Estado::RESUELTO))->count(),
                'total' => (clone $propios)->count(),
            ],
            'por_estado' => $this->porEstado($propios),
            'recientes' => $this->conPlazo((clone $propios)->with(['estado', 'prioridad', 'categoria', 'responsable:id,name'])
                ->orderByDesc('updated_at')->limit(5)->get()),
            'faq_sugeridas' => $faqs->map(fn ($f) => ['id' => $f->id, 'pregunta' => $f->pregunta]),
        ];
    }

    private function soporte(User $usuario): array
    {
        $asignados = Ticket::where('responsable_id', $usuario->id)->noFinales();
        $resueltos30 = DB::table('historial_tickets')
            ->where('usuario_id', $usuario->id)->where('accion', 'resuelto')
            ->where('created_at', '>=', now()->subDays(30))->count();

        return [
            'resumen' => [
                'asignados' => (clone $asignados)->count(),
                'vencidos' => (clone $asignados)->vencidos()->count(),
                'alta_prioridad' => (clone $asignados)->whereHas('prioridad', fn ($q) => $q->where('codigo', 'alta'))->count(),
                'resueltos_30_dias' => $resueltos30,
            ],
            'por_estado' => $this->porEstado($asignados),
            'cola' => $this->conPlazo((clone $asignados)->with(['estado', 'prioridad', 'categoria', 'usuario:id,name,email'])
                ->orderByRaw('(SELECT orden FROM prioridades WHERE prioridades.id = tickets.prioridad_id) NULLS LAST')
                ->orderBy('created_at')->limit(8)->get()),
        ];
    }

    private function director(): array
    {
        $enCurso = Ticket::query()->noFinales();
        $carga = User::role(['soporte_n1', 'soporte_n2'])->where('activo', true)
            ->withCount(['ticketsAsignados as en_curso' => fn ($q) => $q->whereIn('estado_id', Estado::idsNoFinales())])
            ->withCount(['ticketsAsignados as vencidos' => fn ($q) => $q->vencidos()])
            ->with('roles:id,name')
            ->orderByDesc('en_curso')->get();

        return [
            'resumen' => [
                'en_curso' => (clone $enCurso)->count(),
                'sin_asignar' => (clone $enCurso)->whereNull('responsable_id')->count(),
                'vencidos' => (clone $enCurso)->vencidos()->count(),
                'derivaciones_pendientes' => Derivacion::where('decision', 'pendiente')->count(),
                'creados_hoy' => Ticket::whereDate('created_at', today())->count(),
                'resueltos_hoy' => Ticket::whereDate('fecha_resolucion', today())->count(),
            ],
            'por_estado' => $this->porEstado(Ticket::query()),
            'por_nivel' => [
                'n1' => (clone $enCurso)->where('nivel_actual', 1)->count(),
                'n2' => (clone $enCurso)->where('nivel_actual', 2)->count(),
            ],
            'carga_tecnicos' => $carga->map(fn (User $t) => [
                'id' => $t->id, 'name' => $t->name, 'rol' => $t->rol(), 'en_curso' => $t->en_curso, 'vencidos' => $t->vencidos,
            ]),
            'derivaciones' => Derivacion::where('decision', 'pendiente')->with(['ticket:id,codigo,asunto', 'unidad:id,nombre', 'solicitante:id,name'])
                ->orderBy('fecha_solicitud')->limit(5)->get()
                ->map(fn ($d) => [
                    'id' => $d->id, 'tipo' => $d->tipo, 'ticket' => $d->ticket->codigo, 'asunto' => $d->ticket->asunto,
                    'unidad' => $d->unidad->nombre, 'solicitante' => $d->solicitante->name,
                    'fecha_solicitud' => $d->fecha_solicitud->toIso8601String(),
                ]),
            'vencidos' => $this->conPlazo((clone $enCurso)->vencidos()->with(['estado', 'prioridad', 'categoria', 'responsable:id,name'])
                ->orderBy('created_at')->limit(5)->get()),
            'chatbot_30_dias' => DB::table('conversaciones_chatbot')
                ->where('fecha_inicio', '>=', now()->subDays(30))
                ->selectRaw('resultado, count(*) AS total')->groupBy('resultado')->pluck('total', 'resultado'),
        ];
    }

    /** @return array<string, int> conteo por código de estado */
    private function porEstado(Builder $consulta): array
    {
        $conteo = (clone $consulta)->reorder()->selectRaw('estado_id, count(*) AS total')->groupBy('estado_id')->pluck('total', 'estado_id');

        return Estado::orderBy('orden')->get()->mapWithKeys(fn ($e) => [$e->codigo => (int) ($conteo[$e->id] ?? 0)])->all();
    }

    private function conPlazo(Collection $tickets): Collection
    {
        $plazos = $this->plazos->calcular($tickets);
        $tickets->each(fn (Ticket $t) => $t->setAttribute('plazo', $plazos[$t->id] ?? null));

        return TicketResource::collection($tickets)->collection;
    }
}
