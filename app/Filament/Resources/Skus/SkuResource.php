<?php

/*
 * Archivo: app/Filament/Resources/Skus/SkuResource.php
 *
 * Recurso Filament "Tallas de producto" (SKU). Fuera del menú: se abre desde
 * "Historial" en la pestaña Tallas del producto. Pestañas: precios de venta y
 * entradas y salidas.
 */

namespace App\Filament\Resources\Skus;

use App\Domain\Catalogo\Models\Sku;
use App\Filament\RelationManagers\PreciosVentaRelationManager;
use App\Filament\Resources\Skus\Pages\CreateSku;
use App\Filament\Resources\Skus\Pages\EditSku;
use App\Filament\Resources\Skus\Pages\ListSkus;
use App\Filament\Resources\Skus\RelationManagers\MovimientosRelationManager;
use App\Filament\Resources\Skus\Schemas\SkuForm;
use App\Filament\Resources\Skus\Tables\SkusTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class SkuResource extends Resource
{
    protected static ?string $model = Sku::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'codigo';

    /**
     * "Camiseta deportiva La Salle talla 30" en vez del código (regla 16).
     */
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        if (! $record instanceof Sku) {
            return parent::getRecordTitle($record);
        }

        $record->loadMissing(['modelo.prenda', 'modelo.colegio', 'talla']);

        return trim("{$record->modelo?->prenda?->nombre} {$record->modelo?->colegio?->nombre} talla {$record->talla?->codigo}");
    }

    protected static UnitEnum|string|null $navigationGroup = null;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'talla de producto';

    protected static ?string $pluralModelLabel = 'tallas de productos';

    public static function form(Schema $schema): Schema
    {
        return SkuForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SkusTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            PreciosVentaRelationManager::class,
            MovimientosRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSkus::route('/'),
            'create' => CreateSku::route('/create'),
            'edit' => EditSku::route('/{record}/edit'),
        ];
    }
}
