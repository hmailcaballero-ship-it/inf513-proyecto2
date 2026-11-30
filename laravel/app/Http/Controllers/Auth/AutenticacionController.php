<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UsuarioResource;
use App\Models\User;
use App\Services\Bitacora;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Inicio y cierre de sesión SPA (Sanctum, sesión con cookies).
 */
class AutenticacionController extends Controller
{
    public function login(Request $request): UsuarioResource|JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:255'],
            'recordar' => ['sometimes', 'boolean'],
        ]);

        $email = mb_strtolower(trim($datos['email']));
        $clave = 'login:'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($clave, config('helpdesk.login.max_intentos'))) {
            $segundos = RateLimiter::availableIn($clave);
            Bitacora::registrar('login', 'denegado', identificador: $email, detalle: ['motivo' => 'bloqueo_temporal']);

            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => $segundos, 'minutes' => ceil($segundos / 60)]),
            ])->status(429);
        }

        $usuario = User::where('email', $email)->first();

        if (! $usuario || ! Hash::check($datos['password'], $usuario->password)) {
            RateLimiter::hit($clave, config('helpdesk.login.bloqueo_segundos'));
            Bitacora::registrar('login', 'fallo', $usuario, $email, detalle: ['motivo' => 'credenciales']);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if (! $usuario->activo) {
            Bitacora::registrar('login', 'denegado', $usuario, detalle: ['motivo' => 'cuenta_inactiva']);

            return response()->json(['message' => 'Su cuenta está desactivada. Comuníquese con el DEDTE.'], 403);
        }

        if (! $usuario->email_verified_at) {
            Bitacora::registrar('login', 'denegado', $usuario, detalle: ['motivo' => 'correo_no_verificado']);

            return response()->json([
                'message' => 'Debe verificar su correo electrónico antes de iniciar sesión.',
                'codigo' => 'correo_no_verificado',
            ], 403);
        }

        RateLimiter::clear($clave);
        Auth::guard('web')->login($usuario, $request->boolean('recordar'));
        $request->session()->regenerate();
        Bitacora::registrar('login', 'exito', $usuario);

        return new UsuarioResource($usuario->load('perfil'));
    }

    public function usuario(Request $request): UsuarioResource
    {
        return new UsuarioResource($request->user()->load('perfil'));
    }

    public function logout(Request $request): Response
    {
        Bitacora::registrar('logout', 'exito', $request->user());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
