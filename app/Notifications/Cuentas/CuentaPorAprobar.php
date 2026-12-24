<?php

/*
 * Archivo: app/Notifications/Cuentas/CuentaPorAprobar.php
 *
 * Correo al administrador general: alguien confirmó su correo y espera que
 * aprueben su cuenta.
 */

namespace App\Notifications\Cuentas;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Al administrador general: alguien confirmó su correo y espera aprobación.
 */
class CuentaPorAprobar extends Notification
{
    public function __construct(public User $pendiente) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Cuenta por aprobar: {$this->pendiente->name}")
            ->greeting("Hola, {$notifiable->name}")
            ->line("{$this->pendiente->name} ({$this->pendiente->email}) creó una cuenta y espera que la apruebes.")
            ->action('Ver cuentas pendientes', UserResource::getUrl('index', ['tab' => 'pendientes'], panel: 'admin'))
            ->line('Si no conoces a esta persona, recházala.')
            ->salutation('RM Sports');
    }
}
