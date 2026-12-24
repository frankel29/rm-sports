<?php

/*
 * Archivo: app/Filament/Resources/Proveedors/Pages/CreateProveedor.php
 *
 * Página "Crear" de Proveedores (Costos).
 * Qué hace: formulario estándar de Filament con el esquema de ProveedorForm; sin
 * lógica propia.
 */

namespace App\Filament\Resources\Proveedors\Pages;

use App\Filament\Resources\Proveedors\ProveedorResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProveedor extends CreateRecord
{
    protected static string $resource = ProveedorResource::class;
}
