<?php

/*
 * Archivo: app/Filament/Resources/Modelos/Pages/ListModelos.php
 *
 * Página "Lista de productos": tabla ModelosTable y botón Crear.
 * Corregido BUG-01 (2026-12-22): los exteriores también aparecen en
 * Productos, marcados "Conjunto en una funda".
 */

namespace App\Filament\Resources\Modelos\Pages;

use App\Filament\Resources\Modelos\ModeloResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListModelos extends ListRecords
{
    protected static string $resource = ModeloResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
