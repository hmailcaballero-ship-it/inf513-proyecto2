<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CodigoVerificacion extends Notification
{
    public function __construct(private readonly string $codigo) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Código de verificación - '.config('app.name'))
            ->greeting('Hola, '.$notifiable->name)
            ->line('Use el siguiente código para verificar su correo electrónico:')
            ->line('**'.$this->codigo.'**')
            ->line('El código vence en '.config('helpdesk.otp.vigencia_minutos').' minutos.')
            ->line('Si usted no creó una cuenta, ignore este mensaje.')
            ->salutation('Saludos, '.config('app.name'));
    }
}
