<?php

/*
 * Archivo: app/Filament/Resources/Tallas/Tables/TallasTable.php
 *
 * Tabla de tallas ordenada de menor a mayor, con los tipos de prenda que usan
 * cada talla (solo los de la línea del usuario).
 */

namespace App\Filament\Resources\Tallas\Tables;

use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TallasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('skus.modelo.prenda'))
            ->columns([
                TextColumn::make('codigo')
                    ->label('Talla')
                    ->searchable(),
                // La misma talla sirve a varios tipos de prenda (la 40 del
                // exterior y la del saco): cada producto lleva su propio
                // inventario y precio en esa talla.
                TextColumn::make('se_usa_en')
                    ->label('Se usa en')
                    ->getStateUsing(fn (Talla $record) => static::tiposDePrenda($record))
                    ->badge()
                    ->placeholder('Ningún producto todavía'),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->searchable(),
            ])
            // De menor a mayor (28, 30… 44, 45… 75) según el orden interno.
            ->defaultSort('orden')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Tipos de prenda (Exterior, Saco de lana…) de los productos que tienen
     * esta talla. Un administrador de línea solo ve los de su línea.
     *
     * @return array<int, string>
     */
    private static function tiposDePrenda(Talla $talla): array
    {
        return $talla->skus
            ->map(fn (Sku $sku) => $sku->modelo?->prenda?->nombre)
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
