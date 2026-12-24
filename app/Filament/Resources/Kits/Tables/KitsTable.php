<?php

/*
 * Archivo: app/Filament/Resources/Kits/Tables/KitsTable.php
 *
 * Tabla de conjuntos en fundas separadas (casi no se usa: ListKits redirige a
 * Conjuntos). Columnas nombre, colegio, código, línea y activo.
 */

namespace App\Filament\Resources\Kits\Tables;

use App\Domain\Catalogo\Models\Responsable;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class KitsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nombre')
                    ->label('Conjunto')
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('colegio.nombre')
                    ->label('Colegio')
                    ->searchable(),
                TextColumn::make('codigo')
                    ->label('Código')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('responsable.codigo')
                    ->label('Línea')
                    ->badge(),
                IconColumn::make('activo')
                    ->label('Activo')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('responsable_id')
                    ->label('Línea')
                    ->options(fn () => Responsable::query()->pluck('codigo', 'id')),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
