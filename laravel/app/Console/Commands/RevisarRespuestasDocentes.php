<?php

namespace App\Console\Commands;

use App\Services\Tickets\ReceptorRespuestasDocentes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Lee del buzón del sistema (Gmail API) las respuestas de los docentes a las derivaciones
 * abiertas y las registra en los tickets. Lo ejecuta el programador cada 5 minutos
 * (routes/console.php); también se puede lanzar a mano.
 */
class RevisarRespuestasDocentes extends Command
{
    protected $signature = 'docentes:revisar-respuestas';

    protected $description = 'Registra en los tickets las respuestas de los docentes recibidas en Gmail';

    public function handle(ReceptorRespuestasDocentes $receptor): int
    {
        if (! $receptor->habilitado()) {
            $this->components->info('Recepción automática desactivada: faltan GMAIL_CLIENT_ID, GMAIL_CLIENT_SECRET o GMAIL_REFRESH_TOKEN. Las respuestas se registran a mano.');

            return self::SUCCESS;
        }

        try {
            $r = $receptor->revisar();
        } catch (Throwable $e) {
            // Sin conexión, token revocado, cuota: se reintenta en la próxima ejecución.
            Log::warning('Recepción de respuestas de docentes: error de Gmail API', ['error' => $e->getMessage()]);
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Derivaciones abiertas: %d · correos revisados: %d · respuestas registradas: %d · descartados: %d',
            $r['derivaciones'], $r['revisados'], $r['registradas'], $r['descartados'],
        ));

        return self::SUCCESS;
    }
}
