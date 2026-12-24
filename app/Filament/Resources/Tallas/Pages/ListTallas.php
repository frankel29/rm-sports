<?php

/*
 * Archivo: app/Filament/Resources/Tallas/Pages/ListTallas.php
 *
 * Página "Lista" de Tallas (Configuración).
 * Qué hace: muestra la tabla de TallasTable y el botón Crear.
 * BUG-08 (2026-12-22): se puede editar, pero la página Editar avisa si
 * también lo usa la otra línea.
 */

namespace App\Filament\Resources\Tallas\Pages;

use App\Filament\Resources\Tallas\TallaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTallas extends ListRecords
{
    protected static string $resource = TallaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
