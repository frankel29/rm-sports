<?php

/*
 * Archivo: app/Notifications/Cuentas/CrearContrasena.php
 *
 * Correo "Crea tu contraseña" para una cuenta creada por el administrador.
 * Enlace firmado que vence (horas_invitacion) y sirve una sola vez.
 */

namespace App\Notifications\Cuentas;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * El administrador creó la cuenta: la persona elige su propia contraseña.
 * El enlace sirve una sola vez (deja de servir cuando ya hay contraseña).
 */
class CrearContrasena extends Notification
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
        $horas = config('cuentas.horas_invitacion');

        $url = URL::temporarySignedRoute('cuenta.crear-contrasena', now()->addHours($horas), [
            'user' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ]);

        return (new MailMessage)
            ->subject('Crea tu contraseña para RM Sports')
            ->greeting("Hola, {$notifiable->name}")
            ->line('Te crearon una cuenta en el sistema de RM Sports. Toca el botón para elegir tu contraseña.')
            ->action('Crear mi contraseña', $url)
            ->line("El enlace vale {$horas} horas. Si se vence, pide al administrador que te lo vuelva a enviar.")
            ->salutation('RM Sports');
    }
}
