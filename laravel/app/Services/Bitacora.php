<?php

namespace App\Services;

use App\Models\Bitacora as RegistroBitacora;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Registro de auditoría: inicios de sesión, intentos fallidos, IP y accesos a recursos.
 * La tabla es de solo inserción (trigger trg_bitacora_inmutable).
 */
class Bitacora
{
    /**
     * @param  'exito'|'fallo'|'denegado'  $resultado
     */
    public static function registrar(
        string $accion,
        string $resultado,
        ?User $usuario = null,
        ?string $identificador = null,
        ?string $recurso = null,
        ?array $detalle = null,
    ): void {
        $request = request();

        RegistroBitacora::create([
            'usuario_id' => $usuario?->id,
            'identificador' => $identificador ?? $usuario?->email,
            'accion' => $accion,
            'recurso' => $recurso ? Str::limit($recurso, 255, '') : null,
            'direccion_ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, '') ?: null,
            'resultado' => $resultado,
            'detalle' => $detalle,
        ]);
    }
}
