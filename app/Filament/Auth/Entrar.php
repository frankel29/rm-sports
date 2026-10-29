<?php

namespace App\Filament\Auth;

use App\Models\User;
use Filament\Auth\Pages\Login;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Un solo ingreso para toda la familia: sirve igual desde /vender y desde
 * /admin. Después de entrar, cada uno va a su pantalla (ver
 * App\Http\Responses\EntrarResponse).
 */
class Entrar extends Login
{
    public function getHeading(): string|Htmlable
    {
        return 'Entrar';
    }

    protected function isUserAllowedToAccessPanel(Authenticatable $user): bool
    {
        return $user instanceof User && $user->puedeVender();
    }
}
