<?php

/*
 * Archivo: app/Filament/Resources/Tallas/Pages/CreateTalla.php
 *
 * Página "Crear" de Tallas (Configuración).
 * Qué hace: formulario estándar de Filament con el esquema de TallaForm; sin
 * lógica propia.
 * BUG-08 (2026-12-22): se puede editar, pero la página Editar avisa si
 * también lo usa la otra línea.
 */

namespace App\Filament\Resources\Tallas\Pages;

use App\Filament\Resources\Tallas\TallaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTalla extends CreateRecord
{
    protected static string $resource = TallaResource::class;
}
