<?php

/*
 * Archivo: app/Filament/Auth/Entrar.php
 *
 * Pantalla "Entrar": un solo ingreso para /vender y /admin.
 * Qué hace: deja entrar solo cuentas ACTIVAS que puedan vender (vendedores y
 * administradores); a quien acertó la contraseña le explica por qué no entra
 * (pendiente, sin confirmar correo, desactivada).
 */

namespace App\Filament\Auth;

use App\Enums\EstadoCuenta;
use App\Models\User;
use Filament\Auth\Pages\Login;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

/**
 * Un solo ingreso para toda la familia: sirve igual desde /vender y desde
 * /admin. Después de entrar, cada uno va a su pantalla (ver
 * App\Http\Responses\EntrarResponse).
 */
class Entrar extends Login
{
    /**
     * Por qué una cuenta con la contraseña correcta no puede entrar. Solo
     * se muestra a quien ya acertó la contraseña.
     */
    protected ?string $motivoSinAcceso = null;

    public function getHeading(): string|Htmlable
    {
        return 'Entrar';
    }

    protected function isUserAllowedToAccessPanel(Authenticatable $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        $this->motivoSinAcceso = match ($user->estado) {
            EstadoCuenta::PENDIENTE => $user->hasVerifiedEmail()
                ? 'Tu cuenta está esperando que el administrador la apruebe. Te llegará un correo cuando esté lista.'
                : 'Primero confirma tu correo: toca el enlace que te enviamos.',
            EstadoCuenta::INACTIVA => 'Tu cuenta está desactivada. Habla con el administrador.',
            default => null,
        };

        return $user->estaActiva() && $user->puedeVender();
    }

    protected function throwFailureValidationException(): never
    {
        if ($this->motivoSinAcceso !== null) {
            throw ValidationException::withMessages(['data.email' => $this->motivoSinAcceso]);
        }

        parent::throwFailureValidationException();
    }
}
