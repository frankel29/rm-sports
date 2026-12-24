<?php

/*
 * Archivo: app/Filament/Resources/Skus/Schemas/SkuForm.php
 *
 * Formulario de talla de producto: producto, talla, código (automático) y
 * activo.
 */

namespace App\Filament\Resources\Skus\Schemas;

use App\Filament\Forms\CampoCodigo;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class SkuForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('modelo_id')
                    ->label('Producto')
                    ->relationship('modelo', 'codigo', fn ($query) => $query->with(['prenda', 'colegio']))
                    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->prenda->nombre} · {$record->colegio->nombre}")
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('talla_id')
                    ->label('Talla')
                    ->relationship('talla', 'codigo', fn ($query) => $query->orderBy('orden'))
                    ->searchable()
                    ->preload()
                    ->required(),
                CampoCodigo::make(),
                Toggle::make('activo')
                    ->label('Activo')
                    ->default(true),
            ]);
    }
}
