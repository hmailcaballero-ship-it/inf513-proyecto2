<?php

namespace App\Services\Correo;

use Illuminate\Support\Carbon;

/**
 * Mensaje de Gmail API ya interpretado: cabeceras, remitente, autenticación del dominio
 * y texto de la respuesta sin la cita del correo original.
 */
final class CorreoRecibido
{
    /**
     * @param  array<string, list<string>>  $cabeceras  nombres en minúscula
     */
    private function __construct(
        public readonly string $id,
        public readonly Carbon $recibido,
        public readonly array $cabeceras,
        public readonly string $texto,
        public readonly int $adjuntos,
    ) {}

    /** @param  array<string, mixed>  $mensaje  formato `full` de users.messages.get */
    public static function desdeGmail(array $mensaje): self
    {
        $cabeceras = [];
        foreach ($mensaje['payload']['headers'] ?? [] as $h) {
            $cabeceras[strtolower((string) $h['name'])][] = (string) $h['value'];
        }

        $plano = null;
        $html = null;
        $adjuntos = 0;
        self::recorrer($mensaje['payload'] ?? [], $plano, $html, $adjuntos);
        $texto = $plano ?? ($html !== null ? self::htmlATexto($html) : '');

        return new self(
            (string) $mensaje['id'],
            Carbon::createFromTimestampMs((int) ($mensaje['internalDate'] ?? 0)),
            $cabeceras,
            $texto,
            $adjuntos,
        );
    }

    public function cabecera(string $nombre): string
    {
        return $this->cabeceras[strtolower($nombre)][0] ?? '';
    }

    /** Dirección del remitente (From), en minúsculas. */
    public function remitente(): string
    {
        $from = $this->cabecera('From');
        $direccion = preg_match('/<([^<>\s]+@[^<>\s]+)>/', $from, $m) ? $m[1] : trim($from, " \t\"'");

        return mb_strtolower(trim($direccion));
    }

    public function asunto(): string
    {
        return $this->cabecera('Subject');
    }

    /** ¿Responde al correo con este Message-ID (In-Reply-To o References)? */
    public function respondeA(?string $messageId): bool
    {
        if (blank($messageId)) {
            return false;
        }
        $cadena = $this->cabecera('In-Reply-To').' '.$this->cabecera('References');

        return str_contains($cadena, '<'.trim($messageId, '<>').'>');
    }

    /**
     * El dominio del remitente está autenticado por el servidor receptor (Gmail):
     * DMARC aprobado, o SPF/DKIM aprobados y alineados con el dominio del From.
     * Descarta los remitentes falsificados, que solo imitan la cabecera From.
     */
    public function autenticado(): bool
    {
        $resultados = implode(';', $this->cabeceras['authentication-results'] ?? []);
        if ($resultados === '' || preg_match('/\bdmarc=fail\b/i', $resultados)) {
            return false;
        }
        if (preg_match('/\bdmarc=pass\b/i', $resultados)) {
            return true;
        }
        $dominio = substr(strrchr($this->remitente(), '@') ?: '', 1);
        if ($dominio === '') {
            return false;
        }
        if (preg_match('/\bspf=pass\b[^;]*?smtp\.mailfrom=([^\s;]+)/i', $resultados, $m)
            && self::alineados($dominio, substr(strrchr('@'.$m[1], '@'), 1))) {
            return true;
        }
        if (preg_match_all('/\bdkim=pass\b[^;]*?header\.(?:i=@?|d=)([^\s;]+)/i', $resultados, $m)) {
            foreach ($m[1] as $firmante) {
                if (self::alineados($dominio, ltrim($firmante, '@'))) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Texto escrito por el docente: sin la cita del correo original, firma ni espacios sobrantes. */
    public function respuesta(int $maximo): string
    {
        return self::limpiarRespuesta($this->texto, $maximo);
    }

    public static function limpiarRespuesta(string $texto, int $maximo): string
    {
        $lineas = preg_split('/\R/u', str_replace("\u{00A0}", ' ', $texto)) ?: [];
        $util = [];
        foreach ($lineas as $i => $linea) {
            if (self::iniciaCita($lineas, $i)) {
                break;
            }
            $util[] = rtrim($linea);
        }
        $limpio = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $util)) ?? '');

        return mb_strlen($limpio) > $maximo ? rtrim(mb_substr($limpio, 0, $maximo - 1)).'…' : $limpio;
    }

    /** @param  list<string>  $lineas */
    private static function iniciaCita(array $lineas, int $i): bool
    {
        $linea = $lineas[$i];
        if (preg_match('/^\s*>/', $linea)                                         // texto citado
            || preg_match('/^-- ?$/', $linea)                                     // firma estándar
            || preg_match('/^\s*-{2,}\s*(mensaje original|original message)/iu', $linea)
            || preg_match('/^\s*_{10,}\s*$/', $linea)                              // separador de Outlook
            || preg_match('/^\s*(de|from|enviado el|sent)\s*:.*@/iu', $linea)) {     // encabezado de Outlook
            return true;
        }
        // «El jue, 28 nov 2026 a las 10:00, HelpDesk (<x@gmail.com>) escribió:» (puede ocupar dos líneas).
        if (preg_match('/^\s*(el|on)\s/iu', $linea)) {
            $bloque = implode(' ', array_slice($lineas, $i, 3));

            return (bool) preg_match('/(escribió|wrote)\s*:/iu', $bloque);
        }

        return false;
    }

    private static function alineados(string $a, string $b): bool
    {
        $a = mb_strtolower($a);
        $b = mb_strtolower($b);

        return $a === $b || str_ends_with($a, '.'.$b) || str_ends_with($b, '.'.$a);
    }

    private static function recorrer(array $parte, ?string &$plano, ?string &$html, int &$adjuntos): void
    {
        if (filled($parte['filename'] ?? null)) {
            $adjuntos++;

            return;
        }
        $tipo = strtolower((string) ($parte['mimeType'] ?? ''));
        $datos = $parte['body']['data'] ?? null;
        if (is_string($datos) && $datos !== '') {
            $contenido = self::aUtf8(self::base64Url($datos), $parte);
            if ($tipo === 'text/plain' && $plano === null) {
                $plano = $contenido;
            } elseif ($tipo === 'text/html' && $html === null) {
                $html = $contenido;
            }
        }
        foreach ($parte['parts'] ?? [] as $hija) {
            self::recorrer($hija, $plano, $html, $adjuntos);
        }
    }

    private static function base64Url(string $datos): string
    {
        return (string) base64_decode(strtr($datos, '-_', '+/'), false);
    }

    private static function aUtf8(string $contenido, array $parte): string
    {
        $tipo = '';
        foreach ($parte['headers'] ?? [] as $h) {
            if (strcasecmp((string) $h['name'], 'Content-Type') === 0) {
                $tipo = (string) $h['value'];
            }
        }
        $charset = preg_match('/charset="?([\w.-]+)"?/i', $tipo, $m) ? strtoupper($m[1]) : 'UTF-8';
        if ($charset !== 'UTF-8' && $charset !== 'US-ASCII' && in_array($charset, mb_list_encodings(), true)) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', $charset);
        }

        return mb_scrub($contenido, 'UTF-8');
    }

    private static function htmlATexto(string $html): string
    {
        $html = preg_replace('#<(blockquote|style|script)\b.*?</\1>#is', '', $html) ?? $html;   // cita y estilos
        $html = preg_replace('#<br\s*/?>|</(p|div|li|tr|h\d)>#i', "\n", $html) ?? $html;

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
