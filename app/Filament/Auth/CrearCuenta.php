<?php

/*
 * Archivo: app/Filament/Auth/CrearCuenta.php
 *
 * Pantalla "Crear cuenta" (en el ingreso de /vender).
 * Qué hace: cualquiera pide una cuenta; queda PENDIENTE y sin roles hasta que el
 * administrador general la apruebe. Limita intentos, no revela si el correo ya
 * existe y exige contraseña de 8+ con letras y números.
 */

namespace App\Filament\Auth;

use App\Support\Cuentas\GestionCuentas;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\RegistrationResponse;
use Filament\Auth\Pages\Register;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\Rules\Password;

/**
 * Cualquiera puede pedir una cuenta, pero queda PENDIENTE y sin roles hasta
 * que el administrador general la apruebe. No entra al registrarse.
 */
class CrearCuenta extends Register
{
    public function getHeading(): string|Htmlable
    {
        return 'Crear cuenta';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'El administrador aprobará tu cuenta antes de que puedas entrar.';
    }

    public function register(): ?RegistrationResponse
    {
        try {
            $this->rateLimit(3);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        if ($this->isRegisterRateLimited($this->data['email'] ?? '')) {
            return null;
        }

        $data = $this->form->getState();

        app(GestionCuentas::class)->registrar($data['name'], $data['email'], $data['password']);

        // Igual para un correo nuevo y uno que ya tiene cuenta.
        Notification::make()
            ->title('Revisa tu correo')
            ->body('Te enviamos un enlace para confirmar tu correo. Después, el administrador aprobará tu cuenta.')
            ->success()
            ->persistent()
            ->send();

        $this->redirect(filament()->getLoginUrl());

        return null;
    }

    /**
     * Sin "ya existe": no revela qué correos tienen cuenta.
     */
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Correo')
            ->email()
            ->required()
            ->maxLength(255);
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label('Contraseña')
            ->password()
            ->revealable()
            ->required()
            ->rule(Password::default())
            ->same('passwordConfirmation')
            ->helperText('Mínimo 8 caracteres, con letras y números.')
            ->validationAttribute('contraseña');
    }
}
