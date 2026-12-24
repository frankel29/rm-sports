<?php

/*
 * Archivo: app/Filament/Resources/ConfiguracionIvas/ConfiguracionIvaResource.php
 *
 * Recurso Filament "IVA" (Configuración): porcentajes con vigencia. Solo el
 * administrador general entra.
 * Corregido BUG-03 (2026-12-22): no se edita; lo nuevo cierra la vigencia
 * anterior y solo se borra un error de hoy (BorrarErrorDeHoy).
 * Ya no tiene página Editar.
 */

namespace App\Filament\Resources\ConfiguracionIvas;

use App\Domain\Catalogo\Models\ConfiguracionIva;
use App\Filament\Resources\ConfiguracionIvas\Pages\CreateConfiguracionIva;
use App\Filament\Resources\ConfiguracionIvas\Pages\ListConfiguracionIvas;
use App\Filament\Resources\ConfiguracionIvas\Schemas\ConfiguracionIvaForm;
use App\Filament\Resources\ConfiguracionIvas\Tables\ConfiguracionIvasTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ConfiguracionIvaResource extends Resource
{
    protected static ?string $model = ConfiguracionIva::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static UnitEnum|string|null $navigationGroup = 'Configuración';

    protected static ?string $modelLabel = 'IVA';

    protected static ?string $pluralModelLabel = 'Configuración de IVA';

    protected static ?string $navigationLabel = 'IVA';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->esAdminGeneral();
    }

    public static function form(Schema $schema): Schema
    {
        return ConfiguracionIvaForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ConfiguracionIvasTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListConfiguracionIvas::route('/'),
            'create' => CreateConfiguracionIva::route('/create'),
        ];
    }
}
