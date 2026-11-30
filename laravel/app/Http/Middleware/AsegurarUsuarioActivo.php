<?php

namespace App\Http\Middleware;

use App\Services\Bitacora;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra la sesión de un usuario desactivado por el Director en su siguiente petición.
 */
class AsegurarUsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario && ! $usuario->activo) {
            Bitacora::registrar('acceso', 'denegado', $usuario, recurso: $request->method().' '.$request->path(), detalle: ['motivo' => 'cuenta_inactiva']);

            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json(['message' => 'Su cuenta está desactivada. Comuníquese con el DEDTE.'], 403);
        }

        return $next($request);
    }
}
