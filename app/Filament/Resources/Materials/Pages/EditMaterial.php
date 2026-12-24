<?php

/*
 * Archivo: app/Filament/Resources/Materials/Pages/EditMaterial.php
 *
 * Página "Editar" de Materiales (Costos).
 * Qué hace: formulario de MaterialForm y botón Borrar (si el modelo usa
 * SeBorraSoloSinUso, el borrado se cancela y se explica el motivo).
 * Corregido BUG-06 (2026-12-22): un material con historial no se borra; se
 * explica que se desactive.
 */

namespace App\Filament\Resources\Materials\Pages;

use App\Filament\Resources\Materials\MaterialResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMaterial extends EditRecord
{
    protected static string $resource = MaterialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
