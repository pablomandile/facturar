<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A la persona: ya puede usar la app. */
class CuentaAutorizada extends Notification
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Tu cuenta de FacturAR está habilitada')
            ->line('Ya podés usar FacturAR. El primer paso es cargar tus datos fiscales y el certificado de ARCA.')
            ->action('Entrar a FacturAR', route('dashboard'));
    }
}
