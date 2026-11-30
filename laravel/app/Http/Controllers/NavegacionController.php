<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\Pagina;
use App\Models\Visita;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * CU2: menús dinámicos desde la base de datos (filtrados por permisos) y contador de visitas.
 */
class NavegacionController extends Controller
{
    public function menus(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $menus = Menu::with(['pagina:id,ruta', 'permiso:id,name'])
            ->where('activo', true)
            ->orderBy('orden')
            ->get()
            ->filter(fn (Menu $m) => ! $m->permiso || $usuario->can($m->permiso->name));

        $nodo = fn (Menu $m, Collection $hijos) => [
            'id' => $m->id,
            'nombre' => $m->nombre,
            'ruta' => $m->pagina?->ruta,
            'icono' => $m->icono,
            'hijos' => $hijos->values(),
        ];

        $arbol = $menus->whereNull('padre_id')
            ->map(function (Menu $m) use ($menus, $nodo) {
                $hijos = $menus->where('padre_id', $m->id)->map(fn ($h) => $nodo($h, collect()));

                return $nodo($m, $hijos);
            })
            // Un menú agrupador sin página solo se muestra si tiene opciones visibles.
            ->filter(fn ($m) => $m['ruta'] !== null || $m['hijos']->isNotEmpty())
            ->values();

        return response()->json(['data' => $arbol]);
    }

    /** Público: patrones de ruta para identificar la página actual en el frontend. */
    public function paginas(): JsonResponse
    {
        return response()->json(['data' => Pagina::orderBy('id')->get(['id', 'nombre', 'ruta'])]);
    }

    /** Público: registra la visita (el trigger incrementa el contador) y devuelve el total. */
    public function visitar(Request $request): JsonResponse
    {
        $datos = $request->validate(['pagina_id' => ['required', 'integer', Rule::exists('paginas', 'id')]]);

        Visita::create([
            'pagina_id' => $datos['pagina_id'],
            'usuario_id' => $request->user()?->id,
            'direccion_ip' => $request->ip(),
        ]);

        return response()->json(['contador_visitas' => Pagina::whereKey($datos['pagina_id'])->value('contador_visitas')]);
    }
}
