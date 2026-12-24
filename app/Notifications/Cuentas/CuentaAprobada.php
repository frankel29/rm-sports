<?php

/*
 * Archivo: app/Notifications/Cuentas/CuentaAprobada.php
 *
 * Correo que avisa a la persona que el administrador aprobó su cuenta y ya
 * puede entrar.
 */

namespace App\Notifications\Cuentas;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CuentaAprobada extends Notification
{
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
            ->subject('Tu cuenta está lista')
            ->greeting("Hola, {$notifiable->name}")
            ->line('El administrador aprobó tu cuenta. Ya puedes entrar con tu correo y tu contraseña.')
            ->action('Entrar', url('/vender/login'))
            ->salutation('RM Sports');
    }
}
