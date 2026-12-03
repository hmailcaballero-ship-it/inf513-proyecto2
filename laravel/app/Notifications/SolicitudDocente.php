<?php

namespace App\Notifications;

use App\Models\DerivacionDocente;
use App\Services\Correo\ClienteGmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * Correo al docente con la solicitud de intervención. Contiene solo los datos de la solicitud:
 * sin notas internas, conversación ni datos de contacto del estudiante. Se envía de inmediato
 * (no se encola) para saber si el servidor SMTP lo aceptó.
 *
 * Lleva como Message-ID la referencia de la derivación. Con la recepción automática activa
 * (Gmail API), la respuesta va también al buzón del sistema, que la registra en el ticket.
 */
class SolicitudDocente extends Notification
{
    public function __construct(
        private readonly DerivacionDocente $derivacion,
        private readonly string $codigoTicket,
        private readonly string $estudiante,
        private readonly string $encargado,
        private readonly string $correoEncargado,
        private readonly int $nivel,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->derivacion;
        $buzon = config('helpdesk.gmail.buzon');
        $automatica = app(ClienteGmail::class)->habilitado() && filled($buzon);

        $correo = (new MailMessage)
            ->subject("Solicitud de intervención docente · Ticket {$this->codigoTicket} · DEDTE – UAGRM");

        if ($automatica && strcasecmp($buzon, $this->correoEncargado) !== 0) {
            // El buzón va PRIMERO en Reply-To: varios clientes de correo responden solo a la primera
            // dirección, y sin el buzón la respuesta no se registra. El encargado va segundo y en copia,
            // para que «Responder» o «Responder a todos» le lleguen también en esos clientes.
            $correo->replyTo($buzon, (string) config('mail.from.name'))
                ->replyTo($this->correoEncargado, $this->encargado)
                ->cc($this->correoEncargado, $this->encargado);
        } else {
            $correo->replyTo($this->correoEncargado, $this->encargado);
        }
        if (filled($d->referencia_correo)) {
            $correo->withSymfonyMessage(fn (Email $m) => $m->getHeaders()->addIdHeader('Message-ID', $d->referencia_correo));
        }

        return $correo
            ->greeting('Estimado(a) docente:')
            ->line('El Departamento de Educación a Distancia y Tecnología Educativa (DEDTE) de la Universidad Autónoma Gabriel René Moreno solicita su intervención para atender la siguiente incidencia de un estudiante de su materia.')
            ->line("**Ticket:** {$this->codigoTicket}")
            ->line("**Materia:** {$d->materia}")
            ->line("**Estudiante:** {$this->estudiante}")
            ->lineIf(filled($d->registro_estudiante), "**Registro universitario:** {$d->registro_estudiante}")
            ->line("**Asunto:** {$d->asunto}")
            ->line('**Descripción de la incidencia:**')
            ->line($d->detalle)
            ->line("**Encargado de soporte:** {$this->encargado} (Soporte N{$this->nivel})")
            ->line($automatica
                ? 'Le agradeceremos responder a este correo, desde esta misma dirección, con la revisión o la solución. Su respuesta se registrará automáticamente en el HelpDesk del DEDTE y el encargado continuará con la atención del estudiante.'
                : 'Le agradeceremos responder a este correo con la revisión o la solución. El encargado registrará su respuesta en el HelpDesk del DEDTE y continuará con la atención del estudiante.')
            ->salutation("Atentamente,\nMesa de ayuda del DEDTE – UAGRM");
    }
}
