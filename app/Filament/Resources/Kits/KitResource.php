<?php

namespace App\Filament\Resources\Kits;

use App\Domain\Catalogo\Models\Kit;
use App\Filament\RelationManagers\PreciosVentaRelationManager;
use App\Filament\Resources\Kits\Pages\CreateKit;
use App\Filament\Resources\Kits\Pages\EditKit;
use App\Filament\Resources\Kits\Pages\ListKits;
use App\Filament\Resources\Kits\RelationManagers\PreciosEnConjuntoRelationManager;
use App\Filament\Resources\Kits\Schemas\KitForm;
use App\Filament\Resources\Kits\Tables\KitsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class KitResource extends Resource
{
    protected static ?string $model = Kit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'nombre';

    protected static UnitEnum|string|null $navigationGroup = null;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'conjuntos';

    protected static ?string $modelLabel = 'conjunto';

    protected static ?string $pluralModelLabel = 'conjuntos';

    /**
     * "Interior Unidad Educativa Hermano Miguel" en vez del código.
     */
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Kit && $record->colegio && ! str_contains($record->nombre, $record->colegio->nombre)
            ? "{$record->nombre} {$record->colegio->nombre}"
            : parent::getRecordTitle($record);
    }

    public static function form(Schema $schema): Schema
    {
        return KitForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return KitsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            PreciosVentaRelationManager::class,
            PreciosEnConjuntoRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKits::route('/'),
            'create' => CreateKit::route('/create'),
            'edit' => EditKit::route('/{record}/edit'),
        ];
    }
}
