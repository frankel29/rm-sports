<?php

/*
 * Archivo: app/Filament/Resources/Responsables/Pages/EditResponsable.php
 *
 * Página "Editar" de Líneas (RM, GL) (Configuración (solo administrador general)).
 * Qué hace: formulario de ResponsableForm y botón Borrar (si el modelo usa
 * SeBorraSoloSinUso, el borrado se cancela y se explica el motivo).
 */

namespace App\Filament\Resources\Responsables\Pages;

use App\Filament\Resources\Responsables\ResponsableResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditResponsable extends EditRecord
{
    protected static string $resource = ResponsableResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
