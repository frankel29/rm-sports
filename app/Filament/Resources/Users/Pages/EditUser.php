<?php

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
