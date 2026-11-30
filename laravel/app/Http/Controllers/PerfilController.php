<?php

namespace App\Http\Controllers;

use App\Http\Resources\UsuarioResource;
use App\Services\Bitacora;
use App\Support\IdentificadorInstitucional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Datos de la propia cuenta: cualquier usuario autenticado.
 */
class PerfilController extends Controller
{
    public function actualizar(Request $request): UsuarioResource
    {
        $usuario = $request->user();
        $esUsuario = $usuario->hasRole('usuario');
        $request->merge(['name' => trim((string) $request->input('name'))]);
        // Solo si llega: un campo omitido no equivale a borrarlo.
        if ($request->has('identificador_institucional')) {
            $request->merge(['identificador_institucional' => IdentificadorInstitucional::normalizar($request->input('identificador_institucional'))]);
        }
        $perfilId = $esUsuario ? (filter_var($request->input('perfil_id'), FILTER_VALIDATE_INT) ?: null) : null;

        $datos = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:150'],
            // El perfil solo aplica al rol Usuario.
            'perfil_id' => $esUsuario
                ? ['required', 'integer', Rule::exists('perfiles', 'id')->where('activo', true)]
                : ['prohibited'],
            // Los usuarios existentes sin identificador pueden completarlo después.
            'identificador_institucional' => IdentificadorInstitucional::reglas($perfilId, $usuario),
        ], IdentificadorInstitucional::mensajes($perfilId));

        $datos['identificador_institucional'] = IdentificadorInstitucional::valorAGuardar($datos, $perfilId, $usuario);
        $usuario->update($datos);
        Bitacora::registrar('actualizacion_perfil', 'exito', $usuario);

        return new UsuarioResource($usuario->load('perfil'));
    }

    public function cambiarContrasena(Request $request): JsonResponse
    {
        $request->validate([
            'contrasena_actual' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'different:contrasena_actual', Password::defaults()],
        ]);

        $usuario = $request->user();
        $usuario->update(['password' => $request->input('password')]);

        // Cierra las demás sesiones abiertas con la contraseña anterior.
        DB::table('sessions')
            ->where('user_id', $usuario->id)
            ->where('id', '<>', $request->session()->getId())
            ->delete();

        Bitacora::registrar('cambio_contrasena', 'exito', $usuario);

        return response()->json(['message' => 'Contraseña actualizada.']);
    }
}
