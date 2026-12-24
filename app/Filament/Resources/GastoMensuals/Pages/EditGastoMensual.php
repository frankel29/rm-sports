<?php

/*
 * Archivo: app/Filament/Resources/GastoMensuals/Pages/EditGastoMensual.php
 *
 * Página "Editar" de Gastos mensuales (Costos).
 * Qué hace: formulario de GastoMensualForm y botón Borrar (si el modelo usa
 * SeBorraSoloSinUso, el borrado se cancela y se explica el motivo).
 */

namespace App\Filament\Resources\GastoMensuals\Pages;

use App\Filament\Resources\GastoMensuals\GastoMensualResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditGastoMensual extends EditRecord
{
    protected static string $resource = GastoMensualResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
