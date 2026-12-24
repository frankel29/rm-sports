<?php

/*
 * Archivo: app/Filament/Resources/ConfiguracionIvas/Pages/ListConfiguracionIvas.php
 *
 * Página "Lista" de IVA (Configuración (solo administrador general)).
 * Qué hace: muestra la tabla de ConfiguracionIvasTable y el botón Crear.
 * Corregido BUG-03 (2026-12-22): no se edita; lo nuevo cierra la vigencia
 * anterior y solo se borra un error de hoy (BorrarErrorDeHoy).
 */

namespace App\Filament\Resources\ConfiguracionIvas\Pages;

use App\Filament\Resources\ConfiguracionIvas\ConfiguracionIvaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListConfiguracionIvas extends ListRecords
{
    protected static string $resource = ConfiguracionIvaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
