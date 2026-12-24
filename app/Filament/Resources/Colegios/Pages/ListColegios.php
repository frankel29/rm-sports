<?php

/*
 * Archivo: app/Filament/Resources/Colegios/Pages/ListColegios.php
 *
 * Página "Lista" de Colegios (menú principal).
 * Qué hace: muestra la tabla de ColegiosTable y el botón Crear.
 */

namespace App\Filament\Resources\Colegios\Pages;

use App\Filament\Resources\Colegios\ColegioResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListColegios extends ListRecords
{
    protected static string $resource = ColegioResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
