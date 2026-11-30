<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Estado;
use App\Models\Perfil;
use App\Models\Prioridad;
use App\Models\UnidadExterna;
use App\Models\User;
use App\Services\Bitacora;
use App\Support\TextoBusqueda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Catálogos de consulta y su administración por el Director (categorías y unidades externas).
 */
class CatalogoController extends Controller
{
    public const ETIQUETAS_ROL = [
        'director' => 'Director',
        'soporte_n1' => 'Soporte N1',
        'soporte_n2' => 'Soporte N2',
        'usuario' => 'Usuario',
    ];

    /** Público: lo usan el registro y el asistente. */
    public function perfiles(): JsonResponse
    {
        return response()->json(['data' => Perfil::activos()->orderBy('id')->get(['id', 'codigo', 'nombre'])]);
    }

    public function roles(): JsonResponse
    {
        return response()->json([
            'data' => array_map(fn ($rol) => ['nombre' => $rol, 'etiqueta' => self::ETIQUETAS_ROL[$rol]], User::ROLES),
        ]);
    }

    /** Catálogos para formularios y filtros de tickets. */
    public function tickets(): JsonResponse
    {
        return response()->json([
            'categorias' => Categoria::activas()->orderBy('nombre')->get(['id', 'nombre', 'descripcion']),
            'prioridades' => Prioridad::orderBy('orden')->get(['id', 'codigo', 'nombre']),
            'estados' => Estado::orderBy('orden')->get(['id', 'codigo', 'nombre', 'pausa_tiempo', 'es_final']),
        ]);
    }

    public function unidadesActivas(): JsonResponse
    {
        return response()->json(['data' => UnidadExterna::activas()->orderBy('nombre')->get(['id', 'nombre', 'ubicacion', 'contacto'])]);
    }

    /** Técnicos activos de un nivel, con su carga actual (reasignación por el Director). */
    /**
     * Docentes registrados (rol Usuario, perfil Docente, activos y con correo verificado) para
     * elegir el destinatario de una derivación. El perfil es autodeclarado: se pide confirmación.
     */
    public function docentes(Request $request): JsonResponse
    {
        $buscar = $request->validate(['buscar' => ['required', 'string', 'min:2', 'max:100']])['buscar'];

        $docentes = User::role('usuario')
            ->where('activo', true)
            ->whereNotNull('email_verified_at')
            ->whereHas('perfil', fn ($q) => $q->where('codigo', 'docente'))
            ->where(fn ($q) => $q->whereRaw('lower(name) LIKE ?', [TextoBusqueda::like($buscar)])
                ->orWhereRaw('lower(email) LIKE ?', [TextoBusqueda::like($buscar)]))
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'email']);

        return response()->json(['data' => $docentes]);
    }

    public function tecnicos(Request $request): JsonResponse
    {
        $nivel = (int) $request->validate(['nivel' => ['required', Rule::in(['1', '2'])]])['nivel'];

        $tecnicos = User::role($nivel === 2 ? 'soporte_n2' : 'soporte_n1')
            ->where('activo', true)
            ->withCount(['ticketsAsignados as carga' => fn ($q) => $q->whereIn('estado_id', Estado::idsNoFinales())])
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json(['data' => $tecnicos]);
    }

    // ---------- Administración (catalogos.gestionar)

    public function listarCategorias(): JsonResponse
    {
        return response()->json(['data' => Categoria::orderBy('nombre')->get()]);
    }

    public function guardarCategoria(Request $request, ?Categoria $categoria = null): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:120', Rule::unique('categorias', 'nombre')->ignore($categoria)],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'activo' => ['required', 'boolean'],
        ]);

        $categoria ??= new Categoria;
        $nueva = ! $categoria->exists;
        $categoria->fill($datos)->save();
        Bitacora::registrar($nueva ? 'categoria_creada' : 'categoria_actualizada', 'exito', $request->user(), recurso: 'categorias/'.$categoria->id);

        return response()->json(['data' => $categoria], $nueva ? 201 : 200);
    }

    public function listarUnidades(): JsonResponse
    {
        return response()->json(['data' => UnidadExterna::orderBy('nombre')->get()]);
    }

    public function guardarUnidad(Request $request, ?UnidadExterna $unidad = null): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:180', Rule::unique('unidades_externas', 'nombre')->ignore($unidad)],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'contacto' => ['nullable', 'string', 'max:500'],
            'ubicacion' => ['nullable', 'string', 'max:500'],
            'activo' => ['required', 'boolean'],
        ]);

        $unidad ??= new UnidadExterna;
        $nueva = ! $unidad->exists;
        $unidad->fill($datos)->save();
        Bitacora::registrar($nueva ? 'unidad_creada' : 'unidad_actualizada', 'exito', $request->user(), recurso: 'unidades/'.$unidad->id);

        return response()->json(['data' => $unidad], $nueva ? 201 : 200);
    }
}
