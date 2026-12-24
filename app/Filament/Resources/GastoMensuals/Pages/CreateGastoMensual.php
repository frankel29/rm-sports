<?php

/*
 * Archivo: app/Filament/Resources/GastoMensuals/Pages/CreateGastoMensual.php
 *
 * Página "Crear" de Gastos mensuales (Costos).
 * Qué hace: formulario estándar de Filament con el esquema de GastoMensualForm; sin
 * lógica propia.
 */

namespace App\Filament\Resources\GastoMensuals\Pages;

use App\Filament\Resources\GastoMensuals\GastoMensualResource;
use Filament\Resources\Pages\CreateRecord;

class CreateGastoMensual extends CreateRecord
{
    protected static string $resource = GastoMensualResource::class;
}
