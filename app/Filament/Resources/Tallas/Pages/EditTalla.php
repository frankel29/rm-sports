<?php

/*
 * Archivo: app/Filament/Resources/Tallas/Pages/EditTalla.php
 *
 * Página "Editar" de Tallas (Configuración).
 * Qué hace: formulario de TallaForm y botón Borrar (si el modelo usa
 * SeBorraSoloSinUso, el borrado se cancela y se explica el motivo).
 * BUG-08 (2026-12-22): se puede editar, pero la página Editar avisa si
 * también lo usa la otra línea.
 */

namespace App\Filament\Resources\Tallas\Pages;

use App\Filament\Concerns\AvisaSiEsCompartido;
use App\Filament\Resources\Tallas\TallaResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTalla extends EditRecord
{
    // BUG-08: se puede editar, pero avisa si también lo usa la otra línea.
    use AvisaSiEsCompartido;

    protected static string $resource = TallaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
