<?php

/*
 * Archivo: app/Filament/Resources/Colegios/Tables/ColegiosTable.php
 *
 * Tabla de colegios: código, nombre, contacto, teléfono, genérico y activo;
 * editar y borrar en grupo (no se borra un colegio con productos).
 * "Unir con…" (solo administrador general) junta un colegio repetido con el bueno (BUG-09).
 */

namespace App\Filament\Resources\Colegios\Tables;

use App\Filament\Actions\UnirCon;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ColegiosTable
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
                TextColumn::make('contacto')
                    ->label('Contacto')
                    ->searchable(),
                TextColumn::make('telefono')
                    ->label('Teléfono'),
                IconColumn::make('es_generico')
                    ->label('Genérico')
                    ->boolean(),
                IconColumn::make('activo')
                    ->label('Activo')
                    ->boolean(),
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
