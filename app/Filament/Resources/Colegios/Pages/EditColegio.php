<?php

/*
 * Archivo: app/Filament/Resources/Colegios/Pages/EditColegio.php
 *
 * Página "Editar" de Colegios (menú principal).
 * Qué hace: formulario de ColegioForm y botón Borrar (si el modelo usa
 * SeBorraSoloSinUso, el borrado se cancela y se explica el motivo).
 */

namespace App\Filament\Resources\Colegios\Pages;

use App\Filament\Concerns\AvisaSiEsCompartido;
use App\Filament\Resources\Colegios\ColegioResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditColegio extends EditRecord
{
    // BUG-08: se puede editar, pero avisa si también lo usa la otra línea.
    use AvisaSiEsCompartido;

    protected static string $resource = ColegioResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
