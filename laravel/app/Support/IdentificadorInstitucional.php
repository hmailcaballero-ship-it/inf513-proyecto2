<?php

namespace App\Support;

use App\Models\Perfil;
use App\Models\User;
use Closure;

/**
 * Identificador institucional que el usuario declara según su perfil (incremento 01 del esquema).
 * El dato no se verifica institucionalmente: solo se exige según el perfil y se evita que se repita
 * dentro del mismo perfil. No se impone formato; 50 caracteres es un límite técnico.
 */
final class IdentificadorInstitucional
{
    public const MAX = 50;

    /** Perfiles que requieren identificador y su nombre. Visitante no requiere. */
    public const ETIQUETAS = [
        'universitario' => 'registro universitario',
        'docente' => 'código docente',
        'administrativo' => 'código de funcionario',
    ];

    public static function etiqueta(?int $perfilId): ?string
    {
        $codigo = $perfilId ? Perfil::whereKey($perfilId)->value('codigo') : null;

        return self::ETIQUETAS[$codigo] ?? null;
    }

    /** Recorta espacios; vacío equivale a no informado. */
    public static function normalizar(mixed $valor): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    /**
     * Reglas para el perfil indicado. Es obligatorio si el perfil lo usa y se trata de un alta,
     * de un cambio de perfil o de un usuario que ya lo había registrado. Los usuarios existentes
     * sin identificador pueden seguir editando sus datos y completarlo después.
     *
     * @return array<int, mixed>
     */
    public static function reglas(?int $perfilId, ?User $usuario = null): array
    {
        $etiqueta = self::etiqueta($perfilId);
        if ($etiqueta === null) {
            return ['prohibited'];
        }

        // Alta o cambio de perfil: obligatorio. Ya registrado: si se envía, no puede quedar vacío
        // (si se omite, se conserva). Usuario anterior a la mejora sin identificador: opcional.
        $mismoPerfil = $usuario !== null && (int) $usuario->perfil_id === (int) $perfilId;
        $presencia = match (true) {
            ! $mismoPerfil => ['required'],
            filled($usuario->identificador_institucional) => ['sometimes', 'required'],
            default => ['nullable'],
        };

        return [
            ...$presencia,
            'string',
            'max:'.self::MAX,
            function (string $atributo, mixed $valor, Closure $fallar) use ($perfilId, $usuario, $etiqueta) {
                $repetido = User::where('perfil_id', $perfilId)
                    ->whereRaw('lower(identificador_institucional) = ?', [mb_strtolower($valor)])
                    ->when($usuario, fn ($q) => $q->whereKeyNot($usuario->id))
                    ->exists();
                if ($repetido) {
                    $fallar("El {$etiqueta} ya está registrado por otro usuario con el mismo perfil.");
                }
            },
        ];
    }

    /** @return array<string, string> */
    public static function mensajes(?int $perfilId): array
    {
        $etiqueta = self::etiqueta($perfilId) ?? 'identificador institucional';

        return [
            'identificador_institucional.required' => "El {$etiqueta} es obligatorio para el perfil seleccionado.",
            'identificador_institucional.max' => "El {$etiqueta} no puede tener más de ".self::MAX.' caracteres.',
            'identificador_institucional.prohibited' => 'El perfil seleccionado no requiere identificador institucional.',
        ];
    }

    /**
     * Valor a guardar: NULL si el perfil no lo usa; el enviado si llegó en la petición;
     * si no llegó, se conserva el actual mientras el perfil no cambie.
     *
     * @param  array<string, mixed>  $datos
     */
    public static function valorAGuardar(array $datos, ?int $perfilId, ?User $usuario = null): ?string
    {
        if (self::etiqueta($perfilId) === null) {
            return null;
        }
        if (array_key_exists('identificador_institucional', $datos)) {
            return $datos['identificador_institucional'];
        }

        return $usuario && (int) $usuario->perfil_id === (int) $perfilId ? $usuario->identificador_institucional : null;
    }
}
