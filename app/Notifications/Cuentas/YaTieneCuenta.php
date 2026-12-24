<?php

/*
 * Archivo: app/Notifications/Cuentas/YaTieneCuenta.php
 *
 * Correo al dueño de un correo con el que alguien intentó registrarse otra vez
 * (en pantalla se muestra lo mismo que un registro nuevo para no revelar qué
 * correos existen).
 */

namespace App\Notifications\Cuentas;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alguien intentó registrarse con un correo que ya tiene cuenta. En pantalla
 * se muestra lo mismo que a un registro nuevo (para no revelar qué correos
 * existen); el aviso llega solo al dueño del correo.
 */
class YaTieneCuenta extends Notification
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
            ->subject('Ya tienes una cuenta')
            ->greeting("Hola, {$notifiable->name}")
            ->line('Alguien intentó crear una cuenta con tu correo, pero ya tienes una.')
            ->line('Si olvidaste tu contraseña, puedes crear una nueva desde la pantalla de ingreso.')
            ->action('Ir al ingreso', url('/vender/login'))
            ->line('Si no fuiste tú, ignora este mensaje: tu cuenta sigue igual.')
            ->salutation('RM Sports');
    }
}
