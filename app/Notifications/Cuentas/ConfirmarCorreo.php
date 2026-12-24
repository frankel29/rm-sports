<?php

/*
 * Archivo: app/Notifications/Cuentas/ConfirmarCorreo.php
 *
 * Correo "Confirma tu correo" para quien se registró solo. Lleva un enlace
 * firmado que vence (config/cuentas.php: horas_confirmar_correo).
 */

namespace App\Notifications\Cuentas;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Se registró sola: confirma que el correo es suyo antes de que el
 * administrador vea la cuenta para aprobarla.
 */
class ConfirmarCorreo extends Notification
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
        $url = URL::temporarySignedRoute('cuenta.confirmar', now()->addHours(config('cuentas.horas_confirmar_correo')), [
            'user' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ]);

        return (new MailMessage)
            ->subject('Confirma tu correo')
            ->greeting("Hola, {$notifiable->name}")
            ->line('Recibimos tu registro. Toca el botón para confirmar que este correo es tuyo.')
            ->action('Confirmar mi correo', $url)
            ->line('Después, el administrador aprobará tu cuenta y te llegará otro correo.')
            ->line('Si no te registraste, ignora este mensaje.')
            ->salutation('RM Sports');
    }
}
