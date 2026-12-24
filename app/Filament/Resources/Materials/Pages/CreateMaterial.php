<?php

/*
 * Archivo: app/Filament/Resources/Materials/Pages/CreateMaterial.php
 *
 * Página "Crear" de Materiales (Costos).
 * Qué hace: formulario estándar de Filament con el esquema de MaterialForm; sin
 * lógica propia.
 * Corregido BUG-06 (2026-12-22): un material con historial no se borra; se
 * explica que se desactive.
 */

namespace App\Filament\Resources\Materials\Pages;

use App\Filament\Resources\Materials\MaterialResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMaterial extends CreateRecord
{
    protected static string $resource = MaterialResource::class;
}
