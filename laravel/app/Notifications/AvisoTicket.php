<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AvisoTicket extends Notification
{
    public function __construct(private readonly ?Ticket $ticket, private readonly string $contenido) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mensaje = (new MailMessage)
            ->subject(($this->ticket ? "Ticket {$this->ticket->codigo}" : 'Aviso').' - '.config('app.name'))
            ->greeting('Hola, '.$notifiable->name)
            ->line($this->contenido);

        if ($this->ticket) {
            $mensaje->action('Ver ticket', config('helpdesk.frontend_url').'/tickets/'.$this->ticket->codigo);
        }

        return $mensaje->salutation('Saludos, '.config('app.name'));
    }
}
