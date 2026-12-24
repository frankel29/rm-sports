<?php

/*
 * Archivo: app/Filament/Resources/Materials/Schemas/MaterialForm.php
 *
 * Formulario de material: nombre, tipo, unidad, composición, color, ancho,
 * línea, activo y notas. El código lo arma el sistema.
 */

namespace App\Filament\Resources\Materials\Schemas;

use App\Domain\Materiales\Enums\TipoMaterial;
use App\Domain\Materiales\Enums\UnidadMaterial;
use App\Filament\Forms\CampoCodigo;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class MaterialForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                CampoCodigo::make(),
                TextInput::make('nombre')
                    ->label('Nombre')
                    ->required(),
                Select::make('tipo')
                    ->label('Tipo')
                    ->options(TipoMaterial::class)
                    ->required(),
                Select::make('unidad')
                    ->label('Unidad')
                    ->options(UnidadMaterial::class)
                    ->required(),
                TextInput::make('composicion')
                    ->label('Composición'),
                TextInput::make('color')
                    ->label('Color'),
                TextInput::make('ancho_m')
                    ->label('Ancho (m)')
                    ->numeric(),
                Select::make('responsable_id')
                    ->label('Línea')
                    ->relationship('responsable', 'codigo')
                    ->required(),
                Toggle::make('activo')
                    ->label('Activo')
                    ->default(true),
                Textarea::make('notas')
                    ->label('Notas')
                    ->columnSpanFull(),
            ]);
    }
}
