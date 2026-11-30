<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UsuarioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'activo' => $this->activo,
            'correo_verificado' => $this->email_verified_at !== null,
            'rol' => $this->rol(),
            'perfil' => $this->perfil ? [
                'id' => $this->perfil->id,
                'codigo' => $this->perfil->codigo,
                'nombre' => $this->perfil->nombre,
            ] : null,
            // Declarado por el usuario según su perfil; no verificado institucionalmente.
            'identificador_institucional' => $this->identificador_institucional,
            'created_at' => $this->created_at?->toIso8601String(),
            // Solo para el usuario de la sesión: el frontend adapta menús y rutas.
            'permisos' => $this->when(
                $request->routeIs('auth.*', 'perfil.*'),
                fn () => $this->getAllPermissions()->pluck('name')->values(),
            ),
        ];
    }
}
