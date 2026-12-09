<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A los administradores: alguien se registró y espera que lo autoricen. */
class CuentaNuevaPendiente extends Notification
{
    public function __construct(public readonly User $cuenta) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Cuenta nueva para autorizar: {$this->cuenta->name}")
            ->line("{$this->cuenta->name} ({$this->cuenta->email}) se registró en FacturAR y espera que autorices su cuenta.")
            ->action('Ver las cuentas pendientes', route('admin.usuarios.index'));
    }
}
