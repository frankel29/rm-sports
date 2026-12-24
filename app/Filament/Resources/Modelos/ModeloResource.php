<?php

/*
 * Archivo: app/Filament/Resources/Modelos/ModeloResource.php
 *
 * Recurso Filament "Productos" (/admin/productos).
 * Qué hace: lista, crea y edita productos; pestañas Tallas, Piezas del conjunto
 * (si es exterior), Materiales que usa (si se fabrica) y Costos de compra (si
 * se compra). El título muestra "Exterior Unidad Educativa ..." en vez del
 * código.
 */

namespace App\Filament\Resources\Modelos;

use App\Domain\Catalogo\Models\Modelo;
use App\Filament\Resources\Modelos\Pages\CreateModelo;
use App\Filament\Resources\Modelos\Pages\EditModelo;
use App\Filament\Resources\Modelos\Pages\ListModelos;
use App\Filament\Resources\Modelos\RelationManagers\BomLineasRelationManager;
use App\Filament\Resources\Modelos\RelationManagers\CostosCompraRelationManager;
use App\Filament\Resources\Modelos\RelationManagers\PartesRelationManager;
use App\Filament\Resources\Modelos\RelationManagers\SkusRelationManager;
use App\Filament\Resources\Modelos\Schemas\ModeloForm;
use App\Filament\Resources\Modelos\Tables\ModelosTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ModeloResource extends Resource
{
    protected static ?string $model = Modelo::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'codigo';

    protected static UnitEnum|string|null $navigationGroup = null;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'productos';

    protected static ?string $modelLabel = 'producto';

    protected static ?string $pluralModelLabel = 'productos';

    /**
     * "Exterior Unidad Educativa Hermano Miguel" en vez del código.
     */
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Modelo
            ? "{$record->prenda?->nombre} {$record->colegio?->nombre}"
            : parent::getRecordTitle($record);
    }

    public static function form(Schema $schema): Schema
    {
        return ModeloForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ModelosTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            SkusRelationManager::class,
            PartesRelationManager::class,
            BomLineasRelationManager::class,
            CostosCompraRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListModelos::route('/'),
            'create' => CreateModelo::route('/create'),
            'edit' => EditModelo::route('/{record}/edit'),
        ];
    }
}
