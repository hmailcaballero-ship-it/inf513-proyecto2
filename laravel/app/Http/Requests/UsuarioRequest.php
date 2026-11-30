<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\IdentificadorInstitucional;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Alta y edición de usuarios por el Director.
 * El perfil solo aplica al rol Usuario; el personal del DEDTE no tiene perfil.
 */
class UsuarioRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
        ]);
        // Solo si llega: un campo omitido no equivale a borrarlo.
        if ($this->has('identificador_institucional')) {
            $this->merge(['identificador_institucional' => IdentificadorInstitucional::normalizar($this->input('identificador_institucional'))]);
        }
    }

    public function rules(): array
    {
        $usuario = $this->route('usuario');
        $esEdicion = $usuario instanceof User;

        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:254', Rule::unique('users', 'email')->ignore($usuario)],
            'password' => [$esEdicion ? 'nullable' : 'required', 'string', 'confirmed', Password::defaults()],
            'rol' => ['required', Rule::in(User::ROLES)],
            'perfil_id' => [
                'nullable', 'required_if:rol,usuario', 'prohibited_unless:rol,usuario', 'integer',
                Rule::exists('perfiles', 'id')->where('activo', true),
            ],
            'activo' => [$esEdicion ? 'required' : 'sometimes', 'boolean'],
            'identificador_institucional' => IdentificadorInstitucional::reglas(
                $this->input('rol') === 'usuario' ? $this->perfilId() : null,
                $esEdicion ? $usuario : null,
            ),
        ];
    }

    public function messages(): array
    {
        return [
            'perfil_id.required_if' => 'El perfil es obligatorio para el rol Usuario.',
            'perfil_id.prohibited_unless' => 'Solo el rol Usuario tiene perfil.',
            ...IdentificadorInstitucional::mensajes($this->perfilId()),
        ];
    }

    private function perfilId(): ?int
    {
        return filter_var($this->input('perfil_id'), FILTER_VALIDATE_INT) ?: null;
    }
}
