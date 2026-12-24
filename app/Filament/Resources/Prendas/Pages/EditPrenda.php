<?php

/*
 * Archivo: app/Filament/Resources/Prendas/Pages/EditPrenda.php
 *
 * Página "Editar" de Tipos de prenda (Configuración).
 * Qué hace: formulario de PrendaForm y botón Borrar (si el modelo usa
 * SeBorraSoloSinUso, el borrado se cancela y se explica el motivo).
 * BUG-08 (2026-12-22): se puede editar, pero la página Editar avisa si
 * también lo usa la otra línea.
 */

namespace App\Filament\Resources\Prendas\Pages;

use App\Filament\Concerns\AvisaSiEsCompartido;
use App\Filament\Resources\Prendas\PrendaResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPrenda extends EditRecord
{
    // BUG-08: se puede editar, pero avisa si también lo usa la otra línea.
    use AvisaSiEsCompartido;

    protected static string $resource = PrendaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
