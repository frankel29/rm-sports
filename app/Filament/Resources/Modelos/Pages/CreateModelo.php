<?php

/*
 * Archivo: app/Filament/Resources/Modelos/Pages/CreateModelo.php
 *
 * Página "Crear producto": al guardar crea las tallas del rango elegido
 * (SkuGeneratorService::sincronizarRango) y avisa cuántas creó.
 */

namespace App\Filament\Resources\Modelos\Pages;

use App\Domain\Catalogo\Services\SkuGeneratorService;
use App\Filament\Resources\Modelos\ModeloResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateModelo extends CreateRecord
{
    protected static string $resource = ModeloResource::class;

    protected function afterCreate(): void
    {
        $nuevos = app(SkuGeneratorService::class)->sincronizarRango($this->record);

        if ($nuevos > 0) {
            Notification::make()->title("Se crearon {$nuevos} talla(s)")->success()->send();
        }
    }
}
