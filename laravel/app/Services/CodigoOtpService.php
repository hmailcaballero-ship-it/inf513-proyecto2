<?php

namespace App\Services;

use App\Models\CodigoOtp;
use App\Models\User;
use App\Notifications\CodigoVerificacion;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Códigos OTP de verificación de correo (codigos_otp, propósito 'registro').
 * Solo es válido el último código emitido sin usar.
 */
class CodigoOtpService
{
    public const VALIDO = 'valido';

    public const INVALIDO = 'invalido';

    public const AGOTADO = 'agotado';

    public function enviar(User $usuario): void
    {
        $digitos = config('helpdesk.otp.digitos');
        $codigo = str_pad((string) random_int(0, 10 ** $digitos - 1), $digitos, '0', STR_PAD_LEFT);

        $usuario->codigosOtp()->create([
            'proposito' => 'registro',
            'codigo_hash' => Hash::make($codigo),
            'fecha_expiracion' => now()->addMinutes(config('helpdesk.otp.vigencia_minutos')),
        ]);

        try {
            $usuario->notify(new CodigoVerificacion($codigo));
        } catch (Throwable $e) {
            // SMTP rechazado, sin conexión o plantilla sin compilar. Quien llama lo hace dentro de una
            // transacción: la cuenta y el código se revierten y el usuario puede intentarlo de nuevo.
            Log::error('No se pudo enviar el código de verificación', ['error' => get_class($e).': '.$e->getMessage()]);

            throw new HttpException(503, 'No pudimos enviar el código de verificación a su correo. Intente nuevamente en unos minutos.', $e);
        }
    }

    public function puedeReenviar(User $usuario): bool
    {
        $ultimo = $this->ultimo($usuario);

        return ! $ultimo
            || $ultimo->created_at->lte(now()->subSeconds(config('helpdesk.otp.espera_reenvio_segundos')));
    }

    /**
     * @return self::VALIDO|self::INVALIDO|self::AGOTADO
     */
    public function verificar(User $usuario, string $codigo): string
    {
        $otp = $this->ultimo($usuario);

        if (! $otp || $otp->fecha_expiracion->isPast() || $otp->intentos >= config('helpdesk.otp.max_intentos')) {
            return self::AGOTADO;
        }

        if (! Hash::check($codigo, $otp->codigo_hash)) {
            $otp->increment('intentos');

            return self::INVALIDO;
        }

        $otp->update(['fecha_uso' => now()]);

        return self::VALIDO;
    }

    private function ultimo(User $usuario): ?CodigoOtp
    {
        return $usuario->codigosOtp()
            ->where('proposito', 'registro')
            ->whereNull('fecha_uso')
            ->latest('created_at')
            ->latest('id')
            ->first();
    }
}
