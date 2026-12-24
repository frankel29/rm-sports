<?php

/*
 * Archivo: app/Filament/Resources/Proveedors/Pages/ListProveedors.php
 *
 * Página "Lista" de Proveedores (Costos).
 * Qué hace: muestra la tabla de ProveedorsTable y el botón Crear.
 */

namespace App\Filament\Resources\Proveedors\Pages;

use App\Filament\Resources\Proveedors\ProveedorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProveedors extends ListRecords
{
    protected static string $resource = ProveedorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
