<?php

/*
 * Archivo: app/Filament/Resources/Modelos/RelationManagers/SkusRelationManager.php
 *
 * Pestaña "Tallas" del producto: talla, precio vigente con IVA, cuántos quedan
 * (rojo si es negativo) y si se sigue vendiendo; "Historial" abre la talla con
 * sus entradas y salidas.
 */

namespace App\Filament\Resources\Modelos\RelationManagers;

use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Inventario\Services\InventarioService;
use App\Filament\Resources\Skus\SkuResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Las tallas del producto, como en la hoja de precios: talla, precio y
 * cuántos quedan. El historial de entradas y salidas está en cada talla.
 */
class SkusRelationManager extends RelationManager
{
    protected static string $relationship = 'skus';

    protected static ?string $title = 'Tallas';

    protected static ?string $modelLabel = 'talla';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Toggle::make('activo')
                    ->label('Se sigue vendiendo')
                    ->helperText('Apágalo si esta talla ya no se hace ni se vende.'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('talla')->join('tallas', 'tallas.id', '=', 'skus.talla_id')->orderBy('tallas.orden')->select('skus.*'))
            ->columns([
                TextColumn::make('talla.codigo')
                    ->label('Talla')
                    ->weight('bold'),
                TextColumn::make('precio')
                    ->label('Precio')
                    ->state(function (Sku $record) {
                        $precios = app(PrecioVentaService::class);
                        $precio = $precios->vigente($record);

                        return $precio ? $precios->calcularConIva($precio) : null;
                    })
                    ->formatStateUsing(fn ($state) => '$'.number_format((float) $state, 2, ',', '.'))
                    ->placeholder('sin precio'),
                TextColumn::make('quedan')
                    ->label('Quedan')
                    ->state(fn (Sku $record) => app(InventarioService::class)->stock($record))
                    ->numeric()
                    ->color(fn (Sku $record) => app(InventarioService::class)->tieneStockNegativo($record) ? 'danger' : null),
                IconColumn::make('activo')
                    ->label('Se sigue vendiendo')
                    ->boolean(),
            ])
            ->recordActions([
                Action::make('historial')
                    ->label('Historial')
                    ->icon(Heroicon::OutlinedClock)
                    ->url(fn (Sku $record) => SkuResource::getUrl('edit', ['record' => $record])),
                EditAction::make(),
            ]);
    }
}
