<?php

/*
 * Archivo: app/Filament/Resources/Kits/Schemas/KitForm.php
 *
 * Formulario de conjunto en fundas separadas: colegio, nombre, línea dueña,
 * activo, piezas (producto + cantidad, sin repetir) y notas. La talla de cada
 * pieza se elige al vender.
 * Corregido BUG-04 (2026-12-22): el selector de piezas muestra también las
 * de la otra línea.
 */

namespace App\Filament\Resources\Kits\Schemas;

use App\Filament\Forms\CampoCodigo;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class KitForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                CampoCodigo::make(),
                Select::make('colegio_id')
                    ->label('Colegio')
                    ->relationship('colegio', 'nombre')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('nombre')
                    ->label('Nombre')
                    ->required(),
                Select::make('responsable_id')
                    ->label('Línea')
                    ->relationship('responsable', 'codigo')
                    ->required(),
                Toggle::make('activo')
                    ->label('Activo')
                    ->default(true),
                Repeater::make('componentes')
                    ->label('Piezas del conjunto')
                    ->relationship()
                    ->schema([
                        Select::make('modelo_id')
                            ->label('Producto')
                            // Sin el filtro de línea: un conjunto puede llevar piezas de la
                            // otra línea (el interior de RM lleva las medias de GL).
                            ->relationship('modelo', 'codigo', fn ($query) => $query->withoutGlobalScope('responsable')->with(['prenda', 'colegio']))
                            ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->prenda->nombre} · {$record->colegio->nombre}")
                            ->searchable()
                            ->preload()
                            ->distinct()
                            ->required(),
                        TextInput::make('cantidad')
                            ->label('Cantidad')
                            ->numeric()
                            ->minValue(1)
                            ->default(1)
                            ->required(),
                    ])
                    ->columns(2)
                    ->minItems(1)
                    ->defaultItems(2)
                    ->addActionLabel('Agregar pieza')
                    ->helperText('La talla de cada pieza se elige al vender.')
                    ->columnSpanFull(),
                Textarea::make('notas')
                    ->label('Notas')
                    ->columnSpanFull(),
            ]);
    }
}
