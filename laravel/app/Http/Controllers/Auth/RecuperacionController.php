<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Bitacora;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as ReglaContrasena;
use Illuminate\Validation\ValidationException;

/**
 * Recuperación de contraseña (CU1) con el broker estándar de Laravel (password_reset_tokens).
 */
class RecuperacionController extends Controller
{
    public function enviarEnlace(Request $request): JsonResponse
    {
        $datos = $request->validate(['email' => ['required', 'string', 'email', 'max:254']]);
        $email = mb_strtolower(trim($datos['email']));

        // Solo cuentas activas reciben el enlace.
        $estado = Password::sendResetLink(['email' => $email, 'activo' => true]);
        $usuario = User::where('email', $email)->first();

        Bitacora::registrar(
            'solicitud_recuperacion',
            $estado === Password::RESET_LINK_SENT ? 'exito' : 'fallo',
            $usuario,
            $email,
            detalle: ['estado' => $estado],
        );

        // Respuesta genérica: no revela si el correo está registrado.
        return response()->json(['message' => __('passwords.sent')]);
    }

    public function restablecer(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $datos = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'confirmed', ReglaContrasena::defaults()],
        ]);

        $estado = Password::reset(
            [...$datos, 'password_confirmation' => $request->input('password_confirmation'), 'activo' => true],
            function (User $usuario, string $password) {
                $usuario->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    // El enlace llegó a su correo: queda verificado.
                    'email_verified_at' => $usuario->email_verified_at ?? now(),
                ])->save();

                // Cierra las sesiones abiertas con la contraseña anterior.
                DB::table('sessions')->where('user_id', $usuario->id)->delete();

                event(new PasswordReset($usuario));
            },
        );

        $usuario = User::where('email', $datos['email'])->first();

        if ($estado !== Password::PASSWORD_RESET) {
            Bitacora::registrar('restablecimiento_contrasena', 'fallo', $usuario, $datos['email'], detalle: ['estado' => $estado]);

            throw ValidationException::withMessages(['email' => __($estado)]);
        }

        Bitacora::registrar('restablecimiento_contrasena', 'exito', $usuario);

        return response()->json(['message' => __('passwords.reset')]);
    }
}
