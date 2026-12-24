<?php

/*
 * Archivo: app/Providers/Filament/VenderPanelProvider.php
 *
 * Panel de venta /vender (Filament), pensado para celular.
 * Qué hace: una sola página (Vender) sin menú; aquí viven el ingreso general,
 * "Crear cuenta" y "¿Olvidaste tu contraseña?"; los administradores ven un
 * enlace a la administración.
 */

namespace App\Providers\Filament;

use App\Filament\Auth\CrearCuenta;
use App\Filament\Auth\Entrar;
use App\Filament\Auth\MiPerfil;
use App\Filament\Auth\OlvideContrasena;
use App\Filament\Vender\Pages\Vender;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Pantalla de venta para los vendedores (y administradores): una sola
 * página, pensada para el celular, sin menú de administración.
 */
class VenderPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('vender')
            ->path('vender')
            ->login(Entrar::class)
            // Crear cuenta y "¿Olvidaste tu contraseña?" viven en este ingreso,
            // que es la entrada general ("/" lleva aquí).
            ->registration(CrearCuenta::class)
            ->passwordReset(OlvideContrasena::class)
            ->profile(MiPerfil::class)
            // Mismo segundo paso que en la administración: el administrador
            // general también puede entrar por aquí.
            ->multiFactorAuthentication([EmailAuthentication::make()])
            ->brandName('RM Sports')
            ->colors([
                'primary' => Color::Amber,
            ])
            ->navigation(false)
            ->pages([
                Vender::class,
            ])
            ->userMenuItems([
                Action::make('admin')
                    ->label('Ir a la administración')
                    ->icon(Heroicon::OutlinedCog6Tooth)
                    ->url('/admin')
                    ->visible(fn (): bool => (bool) auth()->user()?->esAdmin()),
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
