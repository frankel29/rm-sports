<?php

/*
 * Archivo: app/Filament/Resources/Skus/Pages/ListSkus.php
 *
 * Página "Lista" de Tallas de producto (historial de una talla) (fuera del menú: se abre desde la pestaña Tallas del producto).
 * Qué hace: muestra la tabla de SkusTable y el botón Crear.
 */

namespace App\Filament\Resources\Skus\Pages;

use App\Filament\Resources\Skus\SkuResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSkus extends ListRecords
{
    protected static string $resource = SkuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
