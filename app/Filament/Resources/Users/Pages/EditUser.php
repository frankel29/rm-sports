<?php

/*
 * Archivo: app/Filament/Resources/Users/Pages/EditUser.php
 *
 * Página "Editar usuario": nombre, correo, roles y línea. Sin botón Borrar
 * (para quitar el acceso se desactiva).
 */

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\EditRecord;

/**
 * Sin borrar: para quitar el acceso, "Desactivar" en la lista.
 */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;
}
