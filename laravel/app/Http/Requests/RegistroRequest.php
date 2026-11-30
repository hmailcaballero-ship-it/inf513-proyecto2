<?php

namespace App\Http\Requests;

use App\Support\IdentificadorInstitucional;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Registro público: crea una cuenta con rol Usuario pendiente de verificación OTP.
 */
class RegistroRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:254', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'perfil_id' => ['required', 'integer', Rule::exists('perfiles', 'id')->where('activo', true)],
            // Registro universitario, código docente o de funcionario según el perfil (no verificado).
            'identificador_institucional' => IdentificadorInstitucional::reglas($this->perfilId()),
        ];
    }

    public function messages(): array
    {
        return IdentificadorInstitucional::mensajes($this->perfilId());
    }

    private function perfilId(): ?int
    {
        return filter_var($this->input('perfil_id'), FILTER_VALIDATE_INT) ?: null;
    }
}
