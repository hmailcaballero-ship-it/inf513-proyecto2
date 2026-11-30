<?php

namespace App\Http\Controllers;

use App\Services\Bitacora;
use App\Services\Tickets\ReceptorRespuestasDocentes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Alternativa al programador de Laravel en servidores sin cron: un servicio externo de tareas
 * programadas llama a este punto cada 5 minutos con el token de GMAIL_TOKEN_REVISION
 * (cabecera «Authorization: Bearer ...»). Hace lo mismo que `docentes:revisar-respuestas`.
 *
 * Sin token configurado responde 404 (desactivado). No recibe datos: solo dispara la revisión,
 * que aplica las mismas validaciones del remitente y los mismos bloqueos contra duplicados.
 */
class RecepcionDocentesController extends Controller
{
    public function __invoke(Request $request, ReceptorRespuestasDocentes $receptor): JsonResponse
    {
        $token = (string) config('helpdesk.gmail.token_revision');
        abort_if($token === '', 404);

        if (! hash_equals($token, (string) $request->bearerToken())) {
            Bitacora::registrar('recepcion_docentes', 'denegado', recurso: $request->path());

            return response()->json(['message' => 'No autorizado.'], 401);
        }

        if (! $receptor->habilitado()) {
            return response()->json(['message' => 'Recepción automática desactivada: faltan las credenciales de Gmail API.'], 503);
        }

        try {
            $resumen = $receptor->revisar();
        } catch (Throwable $e) {
            Log::warning('Recepción de respuestas de docentes: error de Gmail API', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'No se pudo consultar Gmail API. Se reintentará en la próxima ejecución.'], 502);
        }

        return response()->json(['data' => $resumen]);
    }
}
