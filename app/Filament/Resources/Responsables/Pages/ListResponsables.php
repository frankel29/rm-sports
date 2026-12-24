<?php

/*
 * Archivo: app/Filament/Resources/Responsables/Pages/ListResponsables.php
 *
 * Página "Lista" de Líneas (RM, GL) (Configuración (solo administrador general)).
 * Qué hace: muestra la tabla de ResponsablesTable y el botón Crear.
 */

namespace App\Filament\Resources\Responsables\Pages;

use App\Filament\Resources\Responsables\ResponsableResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListResponsables extends ListRecords
{
    protected static string $resource = ResponsableResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
