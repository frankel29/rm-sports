<?php

/*
 * Archivo: app/Filament/Resources/Colegios/Pages/CreateColegio.php
 *
 * Página "Crear" de Colegios (menú principal).
 * Qué hace: formulario estándar de Filament con el esquema de ColegioForm; sin
 * lógica propia.
 */

namespace App\Filament\Resources\Colegios\Pages;

use App\Filament\Resources\Colegios\ColegioResource;
use Filament\Resources\Pages\CreateRecord;

class CreateColegio extends CreateRecord
{
    protected static string $resource = ColegioResource::class;
}
