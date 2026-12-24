<?php

/*
 * Archivo: app/Filament/Auth/OlvideContrasena.php
 *
 * Pantalla "¿Olvidaste tu contraseña?".
 * Qué hace: responde siempre lo mismo (exista o no la cuenta); el correo solo
 * sale a cuentas activas que pueden entrar. El enlace vale 60 minutos.
 */

namespace App\Filament\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/**
 * "¿Olvidaste tu contraseña?". La respuesta en pantalla es siempre la misma,
 * exista o no la cuenta, para no revelar qué correos están registrados. El
 * correo solo sale a cuentas activas que pueden entrar (ver
 * User::canAccessPanel, que Filament revisa antes de enviarlo).
 */
class OlvideContrasena extends RequestPasswordReset
{
    protected function getFailureNotification(string $status): ?Notification
    {
        return $this->getSentNotification(Password::RESET_LINK_SENT);
    }

    protected function getSentNotification(string $status): ?Notification
    {
        return Notification::make()
            ->title(__('passwords.sent'))
            ->body('Revisa también la carpeta de spam. El enlace vale 60 minutos.')
            ->success();
    }
}
