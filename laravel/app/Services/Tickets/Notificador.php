<?php

namespace App\Services\Tickets;

use App\Models\Notificacion;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\AvisoTicket;
use Illuminate\Support\Facades\DB;

/**
 * CU5: notificaciones de cambios de ticket. Siempre en el sistema (tabla notificaciones);
 * además por correo cuando se indica (eventos relevantes para el solicitante).
 * El correo se envía después de confirmar la transacción.
 */
class Notificador
{
    public function notificar(User|int|null $destinatario, ?Ticket $ticket, string $tipo, string $contenido, bool $correo = false): void
    {
        if ($destinatario === null) {
            return;
        }

        $usuario = $destinatario instanceof User ? $destinatario : User::find($destinatario);
        if (! $usuario) {
            return;
        }

        Notificacion::create([
            'usuario_id' => $usuario->id,
            'ticket_id' => $ticket?->id,
            'tipo' => $tipo,
            'contenido' => $contenido,
        ]);

        if ($correo && $usuario->activo) {
            DB::afterCommit(fn () => $usuario->notify(new AvisoTicket($ticket, $contenido)));
        }
    }

    /** Notifica a todos los Directores activos. */
    public function aDirectores(?Ticket $ticket, string $tipo, string $contenido): void
    {
        User::role('director')->where('activo', true)->get()
            ->each(fn (User $director) => $this->notificar($director, $ticket, $tipo, $contenido));
    }
}
