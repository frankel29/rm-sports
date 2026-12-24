<?php

/*
 * Archivo: app/Providers/Filament/AdminPanelProvider.php
 *
 * Panel de administración /admin (Filament).
 * Qué hace: ingreso único (Entrar), perfil, verificación en dos pasos por
 * correo, enlace a la pantalla de venta, descubre recursos y páginas, entra
 * directo a Inventario y agrupa Configuración y Costos en el menú. Usa
 * AutenticarAdministracion para mandar a los vendedores a /vender.
 */

namespace App\Providers\Filament;

use App\Filament\Auth\Entrar;
use App\Filament\Auth\MiPerfil;
use App\Filament\Pages\Inventario;
use App\Http\Middleware\AutenticarAdministracion;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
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

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Entrar::class)
            ->profile(MiPerfil::class)
            // Código por correo para el administrador general (ver User::hasEmailAuthentication).
            ->multiFactorAuthentication([EmailAuthentication::make()])
            ->userMenuItems([
                Action::make('vender')
                    ->label('Ir a la pantalla de venta')
                    ->icon(Heroicon::OutlinedShoppingCart)
                    ->url('/vender'),
            ])
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            // Sin escritorio: se entra directo al inventario.
            ->homeUrl(fn (): string => Inventario::getUrl())
            ->navigationGroups([
                NavigationGroup::make('Configuración')->collapsed(),
                NavigationGroup::make('Costos')->collapsed(),
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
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
                AutenticarAdministracion::class,
            ]);
    }
}
