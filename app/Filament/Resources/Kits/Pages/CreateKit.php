<?php

/*
 * Archivo: app/Filament/Resources/Kits/Pages/CreateKit.php
 *
 * Página "Crear conjunto en fundas separadas": formulario KitForm sin lógica
 * propia. Se llega desde Conjuntos → Nuevo conjunto → "cada pieza tiene su funda".
 */

namespace App\Filament\Resources\Kits\Pages;

use App\Filament\Resources\Kits\KitResource;
use Filament\Resources\Pages\CreateRecord;

class CreateKit extends CreateRecord
{
    protected static string $resource = KitResource::class;
}
