<?php

namespace App\Services\Tickets;

use App\Models\DerivacionDocente;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\SolicitudDocente;
use Illuminate\Support\Facades\Notification;

/**
 * Envía la solicitud al correo del docente con el SMTP configurado (MAIL_*), en el momento:
 * si el servidor rechaza el envío, la excepción llega a quien llama.
 */
class EnviadorSolicitudDocente
{
    public function enviar(DerivacionDocente $derivacion, Ticket $ticket, User $encargado): void
    {
        Notification::route('mail', $derivacion->correo_docente)->notifyNow(new SolicitudDocente(
            $derivacion,
            $ticket->codigo,
            $ticket->usuario->name,
            $encargado->name,
            $encargado->email,
            (int) $ticket->nivel_actual,
        ));
    }
}
