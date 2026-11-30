<?php

namespace App\Http\Controllers;

use App\Models\Derivacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Bandeja de derivaciones externas del Director (secuencia 5).
 */
class DerivacionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['decision' => ['nullable', Rule::in(['pendiente', 'aprobada', 'observada', 'rechazada'])]]);

        $derivaciones = Derivacion::with(['ticket:id,codigo,asunto', 'unidad:id,nombre', 'solicitante:id,name', 'director:id,name'])
            ->when($f['decision'] ?? 'pendiente', fn ($q, $d) => $q->where('decision', $d))
            ->orderByDesc('fecha_solicitud')
            ->paginate(15)
            ->withQueryString();

        return response()->json($derivaciones->through(fn (Derivacion $d) => [
            'id' => $d->id,
            'tipo' => $d->tipo,
            'decision' => $d->decision,
            'ticket' => ['codigo' => $d->ticket->codigo, 'asunto' => $d->ticket->asunto],
            'unidad' => $d->unidad->nombre,
            'solicitante' => $d->solicitante->name,
            'director' => $d->director?->name,
            'justificacion' => $d->justificacion,
            'fecha_solicitud' => $d->fecha_solicitud->toIso8601String(),
            'fecha_revision' => $d->fecha_revision?->toIso8601String(),
        ]));
    }
}
