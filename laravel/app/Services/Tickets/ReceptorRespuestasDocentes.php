<?php

namespace App\Services\Tickets;

use App\Models\DerivacionDocente;
use App\Models\Estado;
use App\Services\Correo\ClienteGmail;
use App\Services\Correo\CorreoRecibido;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Recepción automática de respuestas de docentes (Gmail API, solo lectura).
 *
 * Para cada derivación a docente abierta busca en el buzón del sistema los correos del docente
 * posteriores al envío y registra el primero que:
 *  - viene de la misma dirección a la que se envió la solicitud (From = correo_docente),
 *  - con el dominio autenticado por Gmail (DMARC, o SPF/DKIM alineados),
 *  - responde a ese correo (In-Reply-To/References con su Message-ID) o, si el cliente de correo
 *    no conserva esas cabeceras, cita el código del ticket en el asunto,
 *  - y tiene texto propio además de la cita.
 *
 * La respuesta queda en Seguimiento, se notifica al responsable y la atención se reanuda: el
 * ticket nunca se resuelve automáticamente. El registro manual sigue disponible; los duplicados
 * se evitan con el ticket bloqueado y el id de Gmail único (derivaciones_docentes_gmail_uq).
 */
class ReceptorRespuestasDocentes
{
    private const DESCARTADOS = 'gmail.descartado.';

    public function __construct(
        private readonly ClienteGmail $gmail,
        private readonly FlujoTicket $flujo,
    ) {}

    public function habilitado(): bool
    {
        return $this->gmail->habilitado();
    }

    /** @return array{derivaciones: int, revisados: int, registradas: int, descartados: int} */
    public function revisar(): array
    {
        $resumen = ['derivaciones' => 0, 'revisados' => 0, 'registradas' => 0, 'descartados' => 0];

        $abiertas = DerivacionDocente::abiertas()
            ->whereHas('ticket.estado', fn ($q) => $q->where('codigo', Estado::ESPERA_EXTERNA))
            ->with('ticket:id,codigo')
            ->orderBy('enviado_at')
            ->get();

        foreach ($abiertas as $derivacion) {
            $resumen['derivaciones']++;
            $this->revisarDerivacion($derivacion, $resumen);
        }

        return $resumen;
    }

    private function revisarDerivacion(DerivacionDocente $derivacion, array &$resumen): void
    {
        $correo = mb_strtolower($derivacion->correo_docente);
        // after: en segundos (con un minuto de margen); el filtro exacto se aplica abajo.
        $consulta = sprintf('from:%s after:%d -in:sent -in:drafts', $correo, $derivacion->enviado_at->timestamp - 60);
        $ids = $this->gmail->buscar($consulta, (int) config('helpdesk.gmail.max_mensajes', 10));

        // El descarte vale solo para esta derivación: un docente con varias derivaciones abiertas
        // recibe en cada búsqueda los mismos correos, y el que no corresponde a una puede ser la
        // respuesta válida de otra.
        $descartado = fn (string $id) => self::DESCARTADOS.$derivacion->id.'.'.$id;

        $candidatos = [];
        foreach ($ids as $id) {
            if (Cache::has($descartado($id)) || DerivacionDocente::where('gmail_mensaje_id', $id)->exists()) {
                continue;
            }
            $resumen['revisados']++;
            $candidatos[] = CorreoRecibido::desdeGmail($this->gmail->obtener($id));
        }

        // Del más antiguo al más reciente: se registra la primera respuesta válida.
        usort($candidatos, fn (CorreoRecibido $a, CorreoRecibido $b) => $a->recibido <=> $b->recibido);
        foreach ($candidatos as $mensaje) {
            $motivo = $this->motivoDescarte($derivacion, $mensaje, $correo);
            if ($motivo !== null) {
                $resumen['descartados']++;
                Cache::put($descartado($mensaje->id), true, now()->addDays(7));
                Log::info('Respuesta de docente descartada', ['ticket' => $derivacion->ticket->codigo, 'gmail_id' => $mensaje->id, 'motivo' => $motivo]);

                continue;
            }

            $texto = $mensaje->respuesta((int) config('helpdesk.gmail.max_caracteres', 5000));
            if ($mensaje->adjuntos > 0) {
                $texto .= "\n\n(El correo incluye {$mensaje->adjuntos} archivo(s) adjunto(s): revíselos en el buzón del sistema.)";
            }

            if ($this->flujo->registrarRespuestaDocenteRecibida($derivacion, $texto, $mensaje->id)) {
                $resumen['registradas']++;
            }

            return; // Una respuesta por derivación: el resto de los correos ya no corresponde.
        }
    }

    private function motivoDescarte(DerivacionDocente $derivacion, CorreoRecibido $mensaje, string $correo): ?string
    {
        if ($mensaje->remitente() !== $correo) {
            return 'el remitente no es el docente';
        }
        if (! $mensaje->autenticado()) {
            return 'el dominio del remitente no está autenticado (SPF/DKIM/DMARC)';
        }
        if ($mensaje->recibido->lt($derivacion->enviado_at)) {
            return 'es anterior a la solicitud';
        }
        if (! $mensaje->respondeA($derivacion->referencia_correo)
            && ! str_contains(mb_strtoupper($mensaje->asunto()), mb_strtoupper($derivacion->ticket->codigo))) {
            return 'no responde a la solicitud del ticket';
        }
        if ($mensaje->respuesta((int) config('helpdesk.gmail.max_caracteres', 5000)) === '') {
            return 'no tiene texto propio (solo la cita)';
        }

        return null;
    }
}
