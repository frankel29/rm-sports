<?php

/*
 * Archivo: app/Filament/Resources/Materials/Pages/ListMaterials.php
 *
 * Página "Lista" de Materiales (Costos).
 * Qué hace: muestra la tabla de MaterialsTable y el botón Crear.
 * Corregido BUG-06 (2026-12-22): un material con historial no se borra; se
 * explica que se desactive.
 */

namespace App\Filament\Resources\Materials\Pages;

use App\Filament\Resources\Materials\MaterialResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMaterials extends ListRecords
{
    protected static string $resource = MaterialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
