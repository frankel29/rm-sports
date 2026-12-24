<?php

/*
 * Archivo: app/Filament/Resources/ConfiguracionIvas/Tables/ConfiguracionIvasTable.php
 *
 * Tabla de IVA: porcentaje y vigencias; editar y borrar en grupo.
 * Corregido BUG-03 (2026-12-22): no se edita; lo nuevo cierra la vigencia
 * anterior y solo se borra un error de hoy (BorrarErrorDeHoy).
 */

namespace App\Filament\Resources\ConfiguracionIvas\Tables;

use App\Filament\Actions\BorrarErrorDeHoy;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ConfiguracionIvasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('porcentaje')
                    ->label('Porcentaje')
                    ->suffix('%'),
                TextColumn::make('vigente_desde')
                    ->label('Vigente desde')
                    ->date(),
                TextColumn::make('vigente_hasta')
                    ->label('Vigente hasta')
                    ->date()
                    ->placeholder('Vigente'),
            ])
            ->defaultSort('vigente_desde', 'desc')
            // Regla 9: un IVA nuevo cierra el anterior; no se edita y solo se
            // borra un error de hoy.
            ->recordActions([
                BorrarErrorDeHoy::make(),
            ]);
    }
}
