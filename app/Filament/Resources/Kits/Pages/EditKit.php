<?php

/*
 * Archivo: app/Filament/Resources/Kits/Pages/EditKit.php
 *
 * Página "Editar conjunto en fundas separadas": formulario KitForm, pestañas de
 * precios y botón Borrar (no se borra si ya se vendió).
 * Corregido BUG-04 (2026-12-22): el selector de piezas muestra también las
 * de la otra línea.
 */

namespace App\Filament\Resources\Kits\Pages;

use App\Filament\Resources\Kits\KitResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditKit extends EditRecord
{
    protected static string $resource = KitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
