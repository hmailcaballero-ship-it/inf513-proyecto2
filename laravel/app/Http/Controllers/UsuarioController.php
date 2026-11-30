<?php

namespace App\Http\Controllers;

use App\Http\Requests\UsuarioRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\User;
use App\Services\Bitacora;
use App\Support\IdentificadorInstitucional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gestión de usuarios por el Director: Director, Soporte N1/N2 y Usuario.
 * Las cuentas no se eliminan (historial con ON DELETE RESTRICT): se desactivan.
 */
class UsuarioController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'rol' => ['nullable', Rule::in(User::ROLES)],
            'activo' => ['nullable', 'boolean'],
            'perfil_id' => ['nullable', 'integer'],
        ]);

        $usuarios = User::query()
            ->with(['perfil', 'roles'])
            ->when($filtros['buscar'] ?? null, function ($query, string $buscar) {
                $patron = '%'.addcslashes(mb_strtolower($buscar), '\\%_').'%';
                $query->where(fn ($q) => $q
                    ->whereRaw('lower(name) LIKE ?', [$patron])
                    ->orWhereRaw('lower(email) LIKE ?', [$patron]));
            })
            ->when($filtros['rol'] ?? null, fn ($query, string $rol) => $query->role($rol))
            ->when(isset($filtros['activo']), fn ($query) => $query->where('activo', $request->boolean('activo')))
            ->when($filtros['perfil_id'] ?? null, fn ($query, $perfil) => $query->where('perfil_id', $perfil))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return UsuarioResource::collection($usuarios);
    }

    public function show(User $usuario): UsuarioResource
    {
        return new UsuarioResource($usuario->load('perfil'));
    }

    public function store(UsuarioRequest $request): JsonResponse
    {
        $datos = $request->validated();

        $usuario = DB::transaction(function () use ($datos) {
            $usuario = new User([
                'name' => $datos['name'],
                'email' => $datos['email'],
                'password' => $datos['password'],
                'perfil_id' => $datos['perfil_id'] ?? null,
                'identificador_institucional' => IdentificadorInstitucional::valorAGuardar($datos, $datos['perfil_id'] ?? null),
                'activo' => $datos['activo'] ?? true,
            ]);
            // Cuenta creada por el Director: no requiere verificación OTP.
            $usuario->email_verified_at = now();
            $usuario->save();
            $usuario->syncRoles([$datos['rol']]);

            return $usuario;
        });

        Bitacora::registrar('usuario_creado', 'exito', $request->user(),
            recurso: 'usuarios/'.$usuario->id, detalle: ['rol' => $datos['rol']]);

        return (new UsuarioResource($usuario->load('perfil')))->response()->setStatusCode(201);
    }

    public function update(UsuarioRequest $request, User $usuario): UsuarioResource
    {
        $datos = $request->validated();
        $activo = (bool) $datos['activo'];
        $this->protegerDirector($request->user(), $usuario, $datos['rol'], $activo);

        DB::transaction(function () use ($usuario, $datos, $activo) {
            $usuario->fill([
                'name' => $datos['name'],
                'email' => $datos['email'],
                // Antes de cambiar perfil_id: valorAGuardar compara con el perfil actual.
                'identificador_institucional' => IdentificadorInstitucional::valorAGuardar($datos, $datos['perfil_id'] ?? null, $usuario),
                'perfil_id' => $datos['perfil_id'] ?? null,
                'activo' => $activo,
            ]);
            if (! empty($datos['password'])) {
                $usuario->password = $datos['password'];
            }
            $cambios = array_keys($usuario->getDirty());
            $usuario->save();
            $usuario->syncRoles([$datos['rol']]);

            if (! $activo || in_array('password', $cambios, true)) {
                $this->cerrarSesiones($usuario);
            }
        });

        Bitacora::registrar('usuario_actualizado', 'exito', $request->user(),
            recurso: 'usuarios/'.$usuario->id, detalle: ['rol' => $datos['rol'], 'activo' => $activo]);

        return new UsuarioResource($usuario->refresh()->load('perfil'));
    }

    public function estado(Request $request, User $usuario): UsuarioResource
    {
        $request->validate(['activo' => ['required', 'boolean']]);
        $activo = $request->boolean('activo');
        $this->protegerDirector($request->user(), $usuario, $usuario->rol(), $activo);

        $usuario->update(['activo' => $activo]);
        if (! $activo) {
            $this->cerrarSesiones($usuario);
        }

        Bitacora::registrar($activo ? 'usuario_activado' : 'usuario_desactivado', 'exito', $request->user(),
            recurso: 'usuarios/'.$usuario->id);

        return new UsuarioResource($usuario->load('perfil'));
    }

    /**
     * Evita que el sistema quede sin un Director activo.
     */
    private function protegerDirector(User $actual, User $usuario, ?string $rol, bool $activo): void
    {
        if ($actual->is($usuario) && ! $activo) {
            throw ValidationException::withMessages(['activo' => 'No puede desactivar su propia cuenta.']);
        }

        if ($actual->is($usuario) && $rol !== 'director') {
            throw ValidationException::withMessages(['rol' => 'No puede quitarse a sí mismo el rol de Director.']);
        }

        $dejaDeSerDirectorActivo = $usuario->hasRole('director') && $usuario->activo && ($rol !== 'director' || ! $activo);
        $quedaOtro = User::role('director')->where('activo', true)->whereKeyNot($usuario->id)->exists();

        if ($dejaDeSerDirectorActivo && ! $quedaOtro) {
            throw ValidationException::withMessages(['rol' => 'Debe existir al menos un Director activo.']);
        }
    }

    private function cerrarSesiones(User $usuario): void
    {
        DB::table('sessions')->where('user_id', $usuario->id)->delete();
    }
}
