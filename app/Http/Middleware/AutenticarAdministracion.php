<?php

namespace App\Http\Middleware;

use App\Models\User;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * El Authenticate de Filament para la administración: un vendedor que abre
 * el panel vuelve a la pantalla de venta en vez de ver un "403 Forbidden"
 * sin salida. Cualquier otro rol sin acceso sigue recibiendo 403.
 */
class AutenticarAdministracion extends Authenticate
{
    protected function authenticate($request, array $guards): void
    {
        $user = $request->user();

        if ($user instanceof User && $user->puedeVender() && ! $user->esAdmin()) {
            throw new HttpResponseException(redirect('/vender'));
        }

        parent::authenticate($request, $guards);
    }
}
