<?php

/*
 * Archivo: app/Filament/Resources/TarifaManoObras/Pages/ListTarifaManoObras.php
 *
 * Página "Lista" de Tarifas de mano de obra (Costos).
 * Qué hace: muestra la tabla de TarifaManoObrasTable y el botón Crear.
 * Corregido BUG-03 (2026-12-22): no se edita; lo nuevo cierra la vigencia
 * anterior y solo se borra un error de hoy (BorrarErrorDeHoy).
 */

namespace App\Filament\Resources\TarifaManoObras\Pages;

use App\Filament\Resources\TarifaManoObras\TarifaManoObraResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTarifaManoObras extends ListRecords
{
    protected static string $resource = TarifaManoObraResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
