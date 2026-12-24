<?php

/*
 * Archivo: app/Filament/Resources/Modelos/Schemas/ModeloForm.php
 *
 * Formulario de producto: colegio (con alta rápida), tipo de prenda (con alta
 * rápida), género, color, si se fabrica o se compra, proveedor, línea, rango de
 * tallas, "de cuánto en cuánto", activo, revisión y notas. Valida que la talla
 * hasta no vaya antes que la desde y que el paso solo se use con tallas de un
 * número.
 * El "+" de colegio y de tipo de prenda usa las mismas reglas contra repetidos (BUG-09/10).
 */

namespace App\Filament\Resources\Modelos\Schemas;

use App\Domain\Catalogo\Enums\CategoriaPrenda;
use App\Domain\Catalogo\Enums\Genero;
use App\Domain\Catalogo\Enums\TipoAbastecimiento;
use App\Domain\Catalogo\Enums\TipoTalla;
use App\Domain\Catalogo\Models\Talla;
use App\Filament\Forms\CampoCodigo;
use App\Filament\Resources\Colegios\Schemas\ColegioForm;
use App\Filament\Resources\Prendas\Schemas\PrendaForm;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ModeloForm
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
                    ->required()
                    ->createOptionForm([
                        ...ColegioForm::nombreYCodigo(),
                    ]),
                Select::make('prenda_id')
                    ->label('Tipo de prenda')
                    ->relationship('prenda', 'nombre')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->createOptionForm([
                        PrendaForm::campoNombre(),
                        Select::make('categoria')->label('Categoría')->options(CategoriaPrenda::class)->required(),
                    ]),
                Select::make('genero')
                    ->label('Género')
                    ->options(Genero::class),
                TextInput::make('color')
                    ->label('Color'),
                Select::make('tipo_abastecimiento')
                    ->label('¿Se fabrica o se compra?')
                    ->options(TipoAbastecimiento::class)
                    ->required(),
                Select::make('proveedor_id')
                    ->label('Proveedor')
                    ->relationship('proveedor', 'nombre')
                    ->searchable()
                    ->preload()
                    ->createOptionForm([
                        TextInput::make('nombre')->label('Nombre')->required(),
                        TextInput::make('telefono')->label('Teléfono')->tel(),
                    ]),
                Select::make('responsable_id')
                    ->label('Línea')
                    ->relationship('responsable', 'codigo')
                    ->required(),
                Select::make('talla_desde_id')
                    ->label('Talla desde')
                    ->relationship('tallaDesde', 'codigo', fn ($query) => $query->orderBy('orden'))
                    ->searchable()
                    ->preload()
                    ->createOptionForm(self::formularioTalla()),
                Select::make('talla_hasta_id')
                    ->label('Talla hasta')
                    ->relationship('tallaHasta', 'codigo', fn ($query) => $query->orderBy('orden'))
                    ->searchable()
                    ->preload()
                    ->createOptionForm(self::formularioTalla())
                    ->helperText('Al guardar se crean las tallas del rango.')
                    ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                        $desde = Talla::query()->find($get('talla_desde_id'));
                        $hasta = Talla::query()->find($value);

                        if ($desde && $hasta && $desde->orden > $hasta->orden) {
                            $fail("La talla hasta ({$hasta->codigo}) va antes que la talla desde ({$desde->codigo}).");
                        }
                    }),
                self::campoDeCuantoEnCuanto(),
                Toggle::make('activo')
                    ->label('Activo')
                    ->default(true),
                TextInput::make('revision')
                    ->label('Revisión'),
                Textarea::make('notas')
                    ->label('Notas')
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Exteriores de 2 en 2 (28, 30… 44), sacos de 5 en 5 (40, 45… 75). Así
     * el rango no toma las tallas de otros productos que caen en medio.
     */
    public static function campoDeCuantoEnCuanto(string $desde = 'talla_desde_id', string $hasta = 'talla_hasta_id'): Select
    {
        return Select::make('talla_paso')
            ->label('De cuánto en cuánto')
            ->options([
                1 => 'De 1 en 1',
                2 => 'De 2 en 2 (28, 30, 32…)',
                5 => 'De 5 en 5 (40, 45, 50…)',
            ])
            ->placeholder('Todas las tallas que existen en el rango')
            ->helperText('Solo con tallas de un número. Para 4-6, 6-8 o S, M, L, déjalo vacío.')
            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get, $desde, $hasta) {
                if (! $value) {
                    return;
                }

                foreach ([$get($desde), $get($hasta)] as $id) {
                    $talla = Talla::query()->find($id);

                    if ($talla && ! ctype_digit($talla->codigo)) {
                        $fail("La talla {$talla->codigo} no es un número: deja vacío \"De cuánto en cuánto\".");

                        return;
                    }
                }
            });
    }

    private static function formularioTalla(): array
    {
        return [
            TextInput::make('codigo')->label('Código')->required()->unique('tallas', 'codigo'),
            TextInput::make('orden')->label('Orden')->numeric()->required()
                ->helperText('Para tallas de un número, el mismo número (talla 75 = 75).'),
            Select::make('tipo')->label('Tipo')->options(TipoTalla::class)->required(),
        ];
    }
}
