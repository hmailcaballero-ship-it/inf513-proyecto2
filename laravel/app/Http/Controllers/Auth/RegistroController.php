<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistroRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\User;
use App\Services\Bitacora;
use App\Services\CodigoOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registro público de usuarios con verificación de correo por OTP.
 */
class RegistroController extends Controller
{
    public function __construct(private readonly CodigoOtpService $otp) {}

    public function registrar(RegistroRequest $request): JsonResponse
    {
        $usuario = DB::transaction(function () use ($request) {
            $usuario = User::create([...$request->validated(), 'activo' => true]);
            $usuario->assignRole('usuario');
            // Dentro de la transacción: si el correo no sale, no queda una cuenta sin código que
            // impida volver a registrarse con el mismo correo.
            $this->otp->enviar($usuario);

            return $usuario;
        });

        Bitacora::registrar('registro', 'exito', $usuario);

        return response()->json([
            'message' => 'Cuenta creada. Le enviamos un código de verificación a su correo.',
            'email' => $usuario->email,
        ], 201);
    }

    public function verificar(Request $request): UsuarioResource
    {
        $datos = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'codigo' => ['required', 'string', 'digits:'.config('helpdesk.otp.digitos')],
        ]);

        $email = mb_strtolower(trim($datos['email']));
        $usuario = User::where('email', $email)->whereNull('email_verified_at')->where('activo', true)->first();
        $resultado = $usuario ? $this->otp->verificar($usuario, $datos['codigo']) : CodigoOtpService::AGOTADO;

        if ($resultado !== CodigoOtpService::VALIDO) {
            Bitacora::registrar('verificacion_correo', 'fallo', $usuario, $email, detalle: ['motivo' => $resultado]);

            throw ValidationException::withMessages(['codigo' => $resultado === CodigoOtpService::INVALIDO
                ? 'El código es incorrecto.'
                : 'El código expiró o superó el número de intentos. Solicite uno nuevo.']);
        }

        $usuario->forceFill(['email_verified_at' => now()])->save();
        Bitacora::registrar('verificacion_correo', 'exito', $usuario);

        // Correo verificado: inicia la sesión directamente.
        Auth::guard('web')->login($usuario);
        $request->session()->regenerate();
        Bitacora::registrar('login', 'exito', $usuario, detalle: ['origen' => 'verificacion_correo']);

        return new UsuarioResource($usuario->load('perfil'));
    }

    public function reenviar(Request $request): JsonResponse
    {
        $datos = $request->validate(['email' => ['required', 'string', 'email', 'max:254']]);
        $email = mb_strtolower(trim($datos['email']));

        $usuario = User::where('email', $email)->whereNull('email_verified_at')->where('activo', true)->first();

        if ($usuario && ! $this->otp->puedeReenviar($usuario)) {
            $espera = config('helpdesk.otp.espera_reenvio_segundos');

            return response()->json(['message' => "Espere {$espera} segundos antes de solicitar otro código."], 429);
        }

        if ($usuario) {
            DB::transaction(fn () => $this->otp->enviar($usuario));
            Bitacora::registrar('reenvio_codigo', 'exito', $usuario);
        }

        // Misma respuesta exista o no la cuenta: no revela qué correos están registrados.
        return response()->json(['message' => 'Si la cuenta está pendiente de verificación, le enviamos un nuevo código.']);
    }
}
