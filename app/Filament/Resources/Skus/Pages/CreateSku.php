<?php

/*
 * Archivo: app/Filament/Resources/Skus/Pages/CreateSku.php
 *
 * Página "Crear" de Tallas de producto (historial de una talla) (fuera del menú: se abre desde la pestaña Tallas del producto).
 * Qué hace: formulario estándar de Filament con el esquema de SkuForm; sin
 * lógica propia.
 */

namespace App\Filament\Resources\Skus\Pages;

use App\Filament\Resources\Skus\SkuResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSku extends CreateRecord
{
    protected static string $resource = SkuResource::class;
}
