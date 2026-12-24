<?php

/*
 * Archivo: app/Filament/Resources/Proveedors/Pages/EditProveedor.php
 *
 * Página "Editar" de Proveedores (Costos).
 * Qué hace: formulario de ProveedorForm y botón Borrar (si el modelo usa
 * SeBorraSoloSinUso, el borrado se cancela y se explica el motivo).
 */

namespace App\Filament\Resources\Proveedors\Pages;

use App\Filament\Resources\Proveedors\ProveedorResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProveedor extends EditRecord
{
    protected static string $resource = ProveedorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
