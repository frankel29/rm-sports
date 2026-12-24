<?php

/*
 * Archivo: app/Providers/AppServiceProvider.php
 *
 * Configuración general de la aplicación.
 * Qué hace: registra EntrarResponse (a dónde va cada uno al entrar); fija la
 * regla de contraseñas (8+, letras y números); prohíbe comandos que borran la
 * base en producción; y hace que los botones de borrar expliquen por qué algo
 * no se puede borrar (motivoParaNoBorrar).
 */

namespace App\Providers;

use App\Http\Responses\EntrarResponse;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Un solo ingreso: cada uno va a su pantalla según su rol.
        $this->app->bind(LoginResponse::class, EntrarResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // En producción no se puede borrar la base con un comando
        // (migrate:fresh, migrate:reset, migrate:refresh, db:wipe).
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Lo que ya se usó no se borra (ver SeBorraSoloSinUso): se explica por qué.
        DeleteAction::configureUsing(fn (DeleteAction $action) => $action->failureNotificationTitle(
            fn (Model $record): string => method_exists($record, 'motivoParaNoBorrar')
                ? ($record->motivoParaNoBorrar() ?? 'No se pudo borrar.')
                : 'No se pudo borrar.',
        ));

        DeleteBulkAction::configureUsing(fn (DeleteBulkAction $action) => $action->missingBulkProcessingFailureNotificationMessage(
            fn (int $failureCount): string => "{$failureCount} no se borraron porque ya tienen ventas, inventario o productos: desactívalos en vez de borrarlos.",
        ));
    }
}
