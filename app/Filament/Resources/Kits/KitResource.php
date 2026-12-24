<?php

/*
 * Archivo: app/Filament/Resources/Kits/KitResource.php
 *
 * Recurso Filament de conjuntos en fundas separadas (interior, terno jean),
 * ruta /admin/conjuntos/en-fundas-separadas. Fuera del menú: se llega desde la
 * pantalla Conjuntos. Pestañas: precios del conjunto y precio de cada pieza
 * dentro del conjunto.
 */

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

    // En el menú está la pantalla Conjuntos (App\Filament\Pages\Conjuntos), que
    // muestra estos (en fundas separadas) junto con los de una funda.
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'conjuntos/en-fundas-separadas';

    protected static ?string $modelLabel = 'conjunto en fundas separadas';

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
