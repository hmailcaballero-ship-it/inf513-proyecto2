<?php

namespace App\Services\Ia;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Acceso a la API de OpenAI (Chat Completions) con salida JSON estructurada y esquema estricto.
 * Si no hay OPENAI_API_KEY, o la llamada falla o es rechazada, devuelve null y quien la usa
 * aplica su comportamiento sin IA: el sistema nunca depende de la IA para funcionar.
 */
class ClienteIa
{
    public function disponible(): bool
    {
        return filled(config('helpdesk.ia.api_key'));
    }

    /**
     * @param  array<string, mixed>  $esquema  JSON Schema del objeto de respuesta (todas las propiedades requeridas)
     * @param  list<array{role: string, content: string}>  $mensajes
     * @return array<string, mixed>|null
     */
    public function json(string $sistema, array $mensajes, array $esquema, int $maxTokens = 2000): ?array
    {
        if (! $this->disponible()) {
            return null;
        }

        try {
            $respuesta = Http::withToken(config('helpdesk.ia.api_key'))
                ->baseUrl(config('helpdesk.ia.url'))
                ->acceptJson()
                ->timeout(config('helpdesk.ia.timeout'))
                ->retry(2, 300, fn ($e) => $e instanceof ConnectionException
                    || in_array($e->response?->status(), [429, 500, 502, 503], true), throw: false)
                ->post('/chat/completions', [
                    'model' => config('helpdesk.ia.modelo'),
                    'messages' => [['role' => 'system', 'content' => $sistema], ...$mensajes],
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => ['name' => 'respuesta', 'strict' => true, 'schema' => $esquema],
                    ],
                    'max_completion_tokens' => $maxTokens,
                    // Solo para modelos de razonamiento (OPENAI_REASONING_EFFORT); otros no lo admiten.
                    ...array_filter(['reasoning_effort' => config('helpdesk.ia.esfuerzo')]),
                ]);
        } catch (ConnectionException $e) {
            Log::warning('IA: sin conexión con la API', ['mensaje' => $e->getMessage()]);

            return null;
        }

        if ($respuesta->failed()) {
            // Solo el tipo de error: nunca se registra la clave ni la petición.
            Log::warning('IA: error de la API', [
                'estado' => $respuesta->status(),
                'codigo' => $respuesta->json('error.code') ?? $respuesta->json('error.type'),
            ]);

            return null;
        }

        $eleccion = $respuesta->json('choices.0');
        if (($eleccion['finish_reason'] ?? null) !== 'stop' || filled($eleccion['message']['refusal'] ?? null)) {
            Log::warning('IA: respuesta incompleta o rechazada', ['finish_reason' => $eleccion['finish_reason'] ?? null]);

            return null;
        }

        $datos = json_decode((string) ($eleccion['message']['content'] ?? ''), true);

        return is_array($datos) ? $datos : null;
    }
}
