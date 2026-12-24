<?php

/*
 * Archivo: app/Filament/Resources/Prendas/Pages/ListPrendas.php
 *
 * Página "Lista" de Tipos de prenda (Configuración).
 * Qué hace: muestra la tabla de PrendasTable y el botón Crear.
 * BUG-08 (2026-12-22): se puede editar, pero la página Editar avisa si
 * también lo usa la otra línea.
 */

namespace App\Filament\Resources\Prendas\Pages;

use App\Filament\Resources\Prendas\PrendaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPrendas extends ListRecords
{
    protected static string $resource = PrendaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
