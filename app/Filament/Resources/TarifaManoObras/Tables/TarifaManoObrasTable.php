<?php

/*
 * Archivo: app/Filament/Resources/TarifaManoObras/Tables/TarifaManoObrasTable.php
 *
 * Tabla de tarifas de mano de obra; editar y borrar.
 * Corregido BUG-03 (2026-12-22): no se edita; lo nuevo cierra la vigencia
 * anterior y solo se borra un error de hoy (BorrarErrorDeHoy).
 */

namespace App\Filament\Resources\TarifaManoObras\Tables;

use App\Domain\Catalogo\Models\Responsable;
use App\Filament\Actions\BorrarErrorDeHoy;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TarifaManoObrasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('prenda.nombre')
                    ->label('Prenda')
                    ->searchable(),
                TextColumn::make('operacion')
                    ->label('Operación')
                    ->searchable(),
                TextColumn::make('forma_pago')
                    ->label('Forma de pago')
                    ->badge(),
                TextColumn::make('valor')
                    ->label('Valor')
                    ->money('USD'),
                TextColumn::make('responsable.codigo')
                    ->label('Línea')
                    ->badge(),
                TextColumn::make('vigente_desde')
                    ->label('Vigente desde')
                    ->date(),
                TextColumn::make('vigente_hasta')
                    ->label('Vigente hasta')
                    ->date()
                    ->placeholder('Vigente'),
            ])
            ->filters([
                SelectFilter::make('responsable_id')
                    ->label('Línea')
                    ->options(fn () => Responsable::query()->pluck('codigo', 'id')),
            ])
            // Regla 9: una tarifa nueva cierra la anterior; no se edita y solo se
            // borra un error de hoy.
            ->recordActions([
                BorrarErrorDeHoy::make(['prenda_id', 'operacion', 'responsable_id']),
            ]);
    }
}
