<?php

/*
 * Archivo: app/Filament/Resources/Users/Pages/CreateUser.php
 *
 * Página "Nueva cuenta": crea la cuenta activa sin contraseña con
 * GestionCuentas::crear(); a la persona le llega el correo para elegirla.
 */

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Support\Cuentas\GestionCuentas;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(GestionCuentas::class)->crear(
            $data['name'],
            $data['email'],
            $data['roles'],
            $data['responsable_id'] ?? null,
            auth()->user(),
        );
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Cuenta creada. Le enviamos un correo para que elija su contraseña.';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
