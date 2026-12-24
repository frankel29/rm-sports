<?php

/*
 * Archivo: app/Filament/Resources/Skus/Pages/EditSku.php
 *
 * Página "Editar" de Tallas de producto (historial de una talla) (fuera del menú: se abre desde la pestaña Tallas del producto).
 * Qué hace: formulario de SkuForm y botón Borrar (si el modelo usa
 * SeBorraSoloSinUso, el borrado se cancela y se explica el motivo).
 */

namespace App\Filament\Resources\Skus\Pages;

use App\Filament\Resources\Skus\SkuResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSku extends EditRecord
{
    protected static string $resource = SkuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
