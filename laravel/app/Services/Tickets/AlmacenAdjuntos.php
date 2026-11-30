<?php

namespace App\Services\Tickets;

use App\Models\Adjunto;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Adjuntos en el disco privado 'local' (storage/app/private/adjuntos/{ticket}).
 * Si la transacción falla, se eliminan los archivos guardados.
 */
class AlmacenAdjuntos
{
    /**
     * @param  list<UploadedFile>  $archivos
     */
    public function guardar(Ticket $ticket, User $usuario, array $archivos, ?int $mensajeId = null): void
    {
        foreach ($archivos as $archivo) {
            $extension = strtolower($archivo->getClientOriginalExtension() ?: $archivo->extension());
            $ruta = $archivo->storeAs("adjuntos/{$ticket->id}", Str::uuid().'.'.$extension, 'local');

            DB::afterRollBack(fn () => Storage::disk('local')->delete($ruta));

            Adjunto::create([
                'ticket_id' => $ticket->id,
                'mensaje_id' => $mensajeId,
                'usuario_id' => $usuario->id,
                'nombre_archivo' => Str::limit(basename($archivo->getClientOriginalName()), 250, ''),
                'ruta' => $ruta,
                'tipo' => $archivo->getMimeType() ?? 'application/octet-stream',
                'tamano' => $archivo->getSize(),
            ]);
        }
    }

    /** Reglas de validación comunes para los adjuntos de tickets y mensajes. */
    public static function reglas(): array
    {
        $config = config('helpdesk.adjuntos');

        return [
            'adjuntos' => ['nullable', 'array', 'max:'.$config['max_archivos']],
            'adjuntos.*' => ['file', 'max:'.$config['max_kb'], 'extensions:'.implode(',', $config['extensiones'])],
        ];
    }
}
