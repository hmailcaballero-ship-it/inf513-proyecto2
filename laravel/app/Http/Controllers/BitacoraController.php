<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Support\TextoBusqueda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * CU8: consulta de la bitácora (inicios de sesión, intentos fallidos, IP y accesos a recursos).
 */
class BitacoraController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'accion' => ['nullable', 'string', 'max:80'],
            'resultado' => ['nullable', Rule::in(['exito', 'fallo', 'denegado'])],
            'buscar' => ['nullable', 'string', 'max:100'],
            'ip' => ['nullable', 'ip'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        $registros = Bitacora::with('usuario:id,name')
            ->when($f['accion'] ?? null, fn ($q, $a) => $q->where('accion', $a))
            ->when($f['resultado'] ?? null, fn ($q, $r) => $q->where('resultado', $r))
            ->when($f['ip'] ?? null, fn ($q, $ip) => $q->where('direccion_ip', $ip))
            ->when($f['buscar'] ?? null, fn ($q, $b) => $q->where(fn ($q) => $q
                ->whereRaw('lower(identificador) LIKE ?', [TextoBusqueda::like($b)])
                ->orWhereRaw('lower(recurso) LIKE ?', [TextoBusqueda::like($b)])))
            ->when($f['desde'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($f['hasta'] ?? null, fn ($q, $h) => $q->whereDate('created_at', '<=', $h))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return response()->json([
            ...$registros->through(fn (Bitacora $b) => [
                'id' => $b->id,
                'usuario' => $b->usuario?->name,
                'identificador' => $b->identificador,
                'accion' => $b->accion,
                'recurso' => $b->recurso,
                'direccion_ip' => $b->direccion_ip,
                'user_agent' => $b->user_agent,
                'resultado' => $b->resultado,
                'detalle' => $b->detalle,
                'created_at' => $b->created_at->toIso8601String(),
            ])->toArray(),
            'acciones' => Bitacora::distinct()->orderBy('accion')->pluck('accion'),
        ]);
    }
}
