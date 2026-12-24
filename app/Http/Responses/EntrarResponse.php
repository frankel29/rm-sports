<?php

/*
 * Archivo: app/Http/Responses/EntrarResponse.php
 *
 * A dónde va cada uno después de entrar.
 * Qué hace: un administrador va al panel (o a la página de /admin que intentaba
 * abrir, nunca a otro sitio); cualquier otro, a /vender.
 * Registrado en AppServiceProvider como LoginResponse.
 */

namespace App\Http\Responses;

use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * Después de entrar: el administrador va al panel (o a la página que
 * intentaba abrir) y el vendedor, siempre a la pantalla de venta.
 */
class EntrarResponse implements LoginResponse
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        $user = $request->user();

        $pendiente = (string) session()->pull('url.intended', '');

        if ($user instanceof User && $user->esAdmin()) {
            // Vuelve a la página del panel que intentaba abrir (solo la ruta,
            // nunca otro sitio); si venía de la entrada general, al panel.
            $ruta = (string) parse_url($pendiente, PHP_URL_PATH);
            $consulta = parse_url($pendiente, PHP_URL_QUERY);

            return redirect(str_starts_with($ruta, '/admin') ? $ruta.($consulta ? "?{$consulta}" : '') : '/admin');
        }

        return redirect('/vender');
    }
}
