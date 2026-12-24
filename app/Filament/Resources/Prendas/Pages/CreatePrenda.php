<?php

/*
 * Archivo: app/Filament/Resources/Prendas/Pages/CreatePrenda.php
 *
 * Página "Crear" de Tipos de prenda (Configuración).
 * Qué hace: formulario estándar de Filament con el esquema de PrendaForm; sin
 * lógica propia.
 * BUG-08 (2026-12-22): se puede editar, pero la página Editar avisa si
 * también lo usa la otra línea.
 */

namespace App\Filament\Resources\Prendas\Pages;

use App\Filament\Resources\Prendas\PrendaResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePrenda extends CreateRecord
{
    protected static string $resource = PrendaResource::class;
}
