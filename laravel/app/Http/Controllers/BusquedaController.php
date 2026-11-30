<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\PreguntaFrecuente;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TextoBusqueda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Búsqueda global del header: tickets visibles, base de conocimiento, usuarios (si tiene
 * permiso) y secciones del menú. Respeta los permisos del usuario.
 */
class BusquedaController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $texto = trim($request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q']);
        $usuario = $request->user();
        $like = TextoBusqueda::like($texto);
        $tsquery = TextoBusqueda::tsquery($texto);

        $tickets = Ticket::visiblePara($usuario)->with('estado:id,nombre')
            ->where(fn ($q) => $q->whereRaw('lower(tickets.codigo) LIKE ?', [$like])
                ->when($tsquery, fn ($q) => $q->orWhereRaw("tickets.busqueda @@ to_tsquery('spanish', ?)", [$tsquery])))
            ->orderByDesc('updated_at')->limit(5)->get(['id', 'codigo', 'asunto', 'estado_id'])
            ->map(fn ($t) => ['codigo' => $t->codigo, 'asunto' => $t->asunto, 'estado' => $t->estado->nombre]);

        $faqs = PreguntaFrecuente::activas()->buscarTexto($texto)->limit(5)->get(['id', 'pregunta'])
            ->map(fn ($f) => ['id' => $f->id, 'pregunta' => $f->pregunta]);

        $usuarios = $usuario->can('usuarios.ver')
            ? User::where(fn ($q) => $q->whereRaw('lower(name) LIKE ?', [$like])->orWhereRaw('lower(email) LIKE ?', [$like]))
                ->orderBy('name')->limit(5)->get(['id', 'name', 'email'])
            : collect();

        $secciones = Menu::with(['pagina:id,ruta', 'permiso:id,name'])->where('activo', true)->whereNotNull('pagina_id')
            ->whereRaw('lower(nombre) LIKE ?', [$like])->get()
            ->filter(fn ($m) => ! $m->permiso || $usuario->can($m->permiso->name))
            ->map(fn ($m) => ['nombre' => $m->nombre, 'ruta' => $m->pagina->ruta])->values();

        return response()->json(compact('tickets', 'faqs', 'usuarios', 'secciones'));
    }
}
