<?php

namespace App\Services\Correo;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente mínimo de Gmail API (solo lectura) con OAuth 2.0.
 *
 * El refresh token (GMAIL_REFRESH_TOKEN) se obtiene una vez con `php artisan gmail:autorizar`;
 * el token de acceso, de una hora, se guarda cifrado en la caché hasta poco antes de vencer.
 */
class ClienteGmail
{
    public const URL_AUTORIZACION = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const URL_TOKEN = 'https://oauth2.googleapis.com/token';

    public const URL_API = 'https://gmail.googleapis.com/gmail/v1/users/me';

    /** Solo lectura: el sistema nunca envía, borra ni modifica correos por esta vía. */
    public const ALCANCE = 'https://www.googleapis.com/auth/gmail.readonly';

    private const CACHE_TOKEN = 'gmail.token_acceso';

    public function habilitado(): bool
    {
        $c = config('helpdesk.gmail');

        return filled($c['client_id']) && filled($c['client_secret']) && filled($c['refresh_token']);
    }

    /**
     * Ids de los mensajes que cumplen la búsqueda (sintaxis del buscador de Gmail).
     *
     * @return list<string>
     */
    public function buscar(string $consulta, int $maximo): array
    {
        $respuesta = $this->api()->get('/messages', ['q' => $consulta, 'maxResults' => $maximo]);
        $this->exigirExito($respuesta, 'buscar mensajes');

        return array_values(array_map(fn (array $m) => (string) $m['id'], $respuesta->json('messages') ?? []));
    }

    /** Mensaje completo (cabeceras y partes MIME) en el formato de Gmail API. */
    public function obtener(string $id): array
    {
        $respuesta = $this->api()->get('/messages/'.rawurlencode($id), ['format' => 'full']);
        $this->exigirExito($respuesta, 'leer el mensaje');

        return $respuesta->json();
    }

    /** Dirección de la cuenta autorizada (comprobación de la configuración). */
    public function cuenta(?string $tokenAcceso = null): string
    {
        $respuesta = $this->api($tokenAcceso)->get('/profile');
        $this->exigirExito($respuesta, 'leer el perfil');

        return (string) $respuesta->json('emailAddress');
    }

    /**
     * Intercambia el código de autorización por los tokens (flujo de `gmail:autorizar`).
     *
     * @return array{access_token: string, refresh_token?: string, expires_in: int}
     */
    public function canjearCodigo(string $codigo, string $verificador): array
    {
        $respuesta = Http::asForm()->timeout($this->timeout())->post(self::URL_TOKEN, [
            'code' => $codigo,
            'client_id' => config('helpdesk.gmail.client_id'),
            'client_secret' => config('helpdesk.gmail.client_secret'),
            'redirect_uri' => config('helpdesk.gmail.redirect_uri'),
            'grant_type' => 'authorization_code',
            'code_verifier' => $verificador,
        ]);
        $this->exigirExito($respuesta, 'canjear el código de autorización');

        return $respuesta->json();
    }

    private function api(?string $tokenAcceso = null): PendingRequest
    {
        return Http::baseUrl(self::URL_API)
            ->withToken($tokenAcceso ?? $this->tokenAcceso())
            ->acceptJson()
            ->timeout($this->timeout());
    }

    private function tokenAcceso(): string
    {
        $guardado = Cache::get(self::CACHE_TOKEN);
        if (is_string($guardado)) {
            try {
                return Crypt::decryptString($guardado);
            } catch (DecryptException) {
                // Cifrado con otra APP_KEY (otra instalación que comparte la caché): se renueva.
                Cache::forget(self::CACHE_TOKEN);
            }
        }

        $respuesta = Http::asForm()->timeout($this->timeout())->post(self::URL_TOKEN, [
            'client_id' => config('helpdesk.gmail.client_id'),
            'client_secret' => config('helpdesk.gmail.client_secret'),
            'refresh_token' => config('helpdesk.gmail.refresh_token'),
            'grant_type' => 'refresh_token',
        ]);
        // invalid_grant: el refresh token fue revocado o venció; hay que volver a autorizar.
        $this->exigirExito($respuesta, 'renovar el token de acceso');

        $token = (string) $respuesta->json('access_token');
        $segundos = max(60, (int) $respuesta->json('expires_in', 3600) - 120);
        Cache::put(self::CACHE_TOKEN, Crypt::encryptString($token), $segundos);

        return $token;
    }

    private function exigirExito(Response $respuesta, string $operacion): void
    {
        if ($respuesta->successful()) {
            return;
        }
        if ($respuesta->status() === 401) {
            Cache::forget(self::CACHE_TOKEN);
        }
        // OAuth: {"error": "invalid_grant", "error_description": "..."}; API: {"error": {"message": "..."}}.
        $codigo = $respuesta->json('error');
        $detalle = is_string($codigo)
            ? trim($codigo.': '.$respuesta->json('error_description', ''), ': ')
            : (string) $respuesta->json('error.message', '');
        $sugerencia = $codigo === 'invalid_grant' ? ' Vuelva a ejecutar `php artisan gmail:autorizar`.' : '';

        throw new RuntimeException(sprintf('Gmail API: no se pudo %s (HTTP %d) %s.%s', $operacion, $respuesta->status(), $detalle, $sugerencia));
    }

    private function timeout(): int
    {
        return (int) config('helpdesk.gmail.timeout', 15);
    }
}
