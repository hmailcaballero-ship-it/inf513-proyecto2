<?php

namespace App\Http\Controllers;

use App\Models\Notificacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * CU5: notificaciones del usuario.
 */
class NotificacionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $notificaciones = Notificacion::where('usuario_id', $usuario->id)
            ->with('ticket:id,codigo')
            ->when($request->boolean('no_leidas'), fn ($q) => $q->whereNull('fecha_lectura'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return response()->json([
            ...$notificaciones->through(fn (Notificacion $n) => [
                'id' => $n->id,
                'tipo' => $n->tipo,
                'contenido' => $n->contenido,
                'ticket' => $n->ticket?->codigo,
                'leida' => $n->fecha_lectura !== null,
                'created_at' => $n->created_at->toIso8601String(),
            ])->toArray(),
            'no_leidas' => Notificacion::where('usuario_id', $usuario->id)->whereNull('fecha_lectura')->count(),
        ]);
    }

    public function resumen(Request $request): JsonResponse
    {
        return response()->json([
            'no_leidas' => Notificacion::where('usuario_id', $request->user()->id)->whereNull('fecha_lectura')->count(),
        ]);
    }

    public function marcarLeida(Request $request, Notificacion $notificacion): Response
    {
        if ($notificacion->usuario_id !== $request->user()->id) {
            throw new NotFoundHttpException;
        }
        $notificacion->fecha_lectura ??= now();
        $notificacion->save();

        return response()->noContent();
    }

    public function marcarTodas(Request $request): Response
    {
        Notificacion::where('usuario_id', $request->user()->id)->whereNull('fecha_lectura')->update(['fecha_lectura' => now()]);

        return response()->noContent();
    }
}
