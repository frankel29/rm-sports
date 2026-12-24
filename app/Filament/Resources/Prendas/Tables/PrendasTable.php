<?php

/*
 * Archivo: app/Filament/Resources/Prendas/Tables/PrendasTable.php
 *
 * Tabla de tipos de prenda: código, nombre y categoría; editar y borrar (no se
 * borra si ya se usa).
 * "Unir con…" (solo administrador general) junta un tipo de prenda repetido con el bueno (BUG-10).
 */

namespace App\Filament\Resources\Prendas\Tables;

use App\Filament\Actions\UnirCon;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PrendasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('codigo')
                    ->label('Código')
                    ->searchable(),
                TextColumn::make('nombre')
                    ->label('Nombre')
                    ->searchable(),
                TextColumn::make('categoria')
                    ->label('Categoría')
                    ->badge()
                    ->searchable(),
            ])
            ->recordActions([
                EditAction::make(),
                // BUG-09/10: unir repetidos (solo administrador general).
                UnirCon::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
