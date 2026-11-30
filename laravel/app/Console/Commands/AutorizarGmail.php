<?php

namespace App\Console\Commands;

use App\Services\Correo\ClienteGmail;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

/**
 * Autorización OAuth 2.0 (una sola vez) del buzón que lee el sistema. Flujo para cliente de
 * escritorio con PKCE: muestra la URL de consentimiento, recibe la dirección a la que Google
 * redirige y muestra el GMAIL_REFRESH_TOKEN para copiarlo al .env. No escribe ningún archivo.
 */
class AutorizarGmail extends Command
{
    protected $signature = 'gmail:autorizar';

    protected $description = 'Obtiene el refresh token de Gmail API (OAuth 2.0, solo lectura) para la recepción de respuestas de docentes';

    public function handle(ClienteGmail $gmail): int
    {
        $config = config('helpdesk.gmail');
        if (blank($config['client_id']) || blank($config['client_secret'])) {
            $this->components->error('Defina primero GMAIL_CLIENT_ID y GMAIL_CLIENT_SECRET en el .env (ver docs/gmail_api.md).');

            return self::FAILURE;
        }

        $verificador = Str::random(64);
        $estado = Str::random(32);
        $url = ClienteGmail::URL_AUTORIZACION.'?'.http_build_query([
            'client_id' => $config['client_id'],
            'redirect_uri' => $config['redirect_uri'],
            'response_type' => 'code',
            'scope' => ClienteGmail::ALCANCE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $estado,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verificador, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'login_hint' => $config['buzon'],
        ]);

        $this->line('1. Abra esta dirección en el navegador e ingrese con la cuenta del buzón del sistema'.($config['buzon'] ? " ({$config['buzon']})" : '').':');
        $this->newLine();
        $this->line($url);
        $this->newLine();
        $this->line('2. Acepte el permiso de solo lectura. El navegador irá a '.$config['redirect_uri'].' y mostrará un error de conexión: es lo esperado.');
        $pegado = trim((string) $this->ask('3. Copie la dirección completa de la barra del navegador y péguela aquí'));

        $consulta = [];
        parse_str((string) parse_url($pegado, PHP_URL_QUERY), $consulta);
        if (isset($consulta['error'])) {
            $this->components->error("Google rechazó la autorización: {$consulta['error']}");

            return self::FAILURE;
        }
        if (($consulta['state'] ?? null) !== $estado || blank($consulta['code'] ?? null)) {
            $this->components->error('La dirección no corresponde a esta autorización (falta el código o el parámetro state no coincide). Vuelva a ejecutar el comando.');

            return self::FAILURE;
        }

        try {
            $tokens = $gmail->canjearCodigo($consulta['code'], $verificador);
            $cuenta = $gmail->cuenta($tokens['access_token']);
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if (blank($tokens['refresh_token'] ?? null)) {
            $this->components->error('Google no entregó un refresh token. Revoque el acceso de la aplicación en https://myaccount.google.com/permissions y vuelva a ejecutar el comando.');

            return self::FAILURE;
        }

        $this->components->info("Cuenta autorizada: {$cuenta}");
        if (filled($config['buzon']) && strcasecmp($cuenta, $config['buzon']) !== 0) {
            $this->components->warn("La cuenta autorizada no es el buzón configurado ({$config['buzon']}): las respuestas llegan a GMAIL_BUZON / MAIL_FROM_ADDRESS.");
        }
        $this->line('4. Agregue esta línea al .env (es una credencial: no la comparta ni la versione):');
        $this->newLine();
        $this->line('GMAIL_REFRESH_TOKEN='.$tokens['refresh_token']);
        $this->newLine();

        return self::SUCCESS;
    }
}
