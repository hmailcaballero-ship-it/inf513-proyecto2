<?php

namespace App\Http\Middleware;

use App\Services\Bitacora;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registra en la bitácora cada acceso de un usuario autenticado a un recurso de la API.
 * Los accesos denegados (403) los registra el manejador de excepciones.
 */
class RegistrarAcceso
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);
        $estado = $respuesta->getStatusCode();

        if ($estado !== Response::HTTP_FORBIDDEN && $request->user()) {
            Bitacora::registrar(
                'acceso',
                $estado < 400 ? 'exito' : 'fallo',
                $request->user(),
                recurso: $request->method().' '.$request->path(),
                detalle: ['estado' => $estado],
            );
        }

        return $respuesta;
    }
}
