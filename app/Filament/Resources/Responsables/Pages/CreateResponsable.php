<?php

/*
 * Archivo: app/Filament/Resources/Responsables/Pages/CreateResponsable.php
 *
 * Página "Crear" de Líneas (RM, GL) (Configuración (solo administrador general)).
 * Qué hace: formulario estándar de Filament con el esquema de ResponsableForm; sin
 * lógica propia.
 */

namespace App\Filament\Resources\Responsables\Pages;

use App\Filament\Resources\Responsables\ResponsableResource;
use Filament\Resources\Pages\CreateRecord;

class CreateResponsable extends CreateRecord
{
    protected static string $resource = ResponsableResource::class;
}
