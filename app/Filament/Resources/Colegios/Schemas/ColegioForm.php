<?php

/*
 * Archivo: app/Filament/Resources/Colegios/Schemas/ColegioForm.php
 *
 * Formulario de colegio: nombre (el código UE+iniciales se va mostrando
 * mientras se escribe), contacto, teléfono, genérico, activo y notas.
 * nombreYCodigo() también se usa en el alta rápida de colegio desde Productos.
 * BUG-09 (2026-12-23): no deja un nombre repetido y avisa si parece un tipo de prenda.
 */

namespace App\Filament\Resources\Colegios\Schemas;

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Services\NombresCatalogo;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class ColegioForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                ...self::nombreYCodigo(),
                TextInput::make('contacto')
                    ->label('Contacto'),
                TextInput::make('telefono')
                    ->label('Teléfono')
                    ->tel(),
                Toggle::make('es_generico')
                    ->label('Es genérico (sin colegio)')
                    ->default(false),
                Toggle::make('activo')
                    ->label('Activo')
                    ->default(true),
                Textarea::make('notas')
                    ->label('Notas')
                    ->columnSpanFull(),
            ]);
    }

    /**
     * El código no se escribe: se va armando mientras se escribe el nombre
     * (UE + iniciales) y se guarda al crear. Un colegio ya creado conserva
     * su código aunque se corrija el nombre.
     *
     * @return array<int, TextInput>
     */
    public static function nombreYCodigo(): array
    {
        return [
            TextInput::make('nombre')
                ->label('Nombre')
                ->placeholder('Unidad Educativa Hermano Miguel')
                ->required()
                // BUG-09: no se repite un colegio ("hermano miguel" = "Unidad Educativa Hermano Miguel").
                ->rule(fn (mixed $record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                    // REV-06: un colegio que ya quedó repetido se puede guardar si no se cambia el nombre.
                    if ($record instanceof Colegio && $record->exists
                        && NombresCatalogo::normalizarColegio($record->getOriginal('nombre')) === NombresCatalogo::normalizarColegio($value)) {
                        return;
                    }

                    $existente = NombresCatalogo::colegioRepetido($value, $record instanceof Colegio ? $record->getKey() : null);

                    if ($existente) {
                        $fail("Ya existe: {$existente->nombre}. Elígelo de la lista en vez de crearlo otra vez.");
                    }
                })
                ->hint(fn (?string $state) => NombresCatalogo::pareceUnaPrenda($state) ? '¿Seguro? Eso parece un tipo de prenda, no un colegio.' : null)
                ->hintColor('warning')
                ->live(debounce: 400)
                ->afterStateUpdated(function (Set $set, ?string $state, mixed $record) {
                    // En el alta rápida desde un producto, $record es el producto.
                    if (! ($record instanceof Colegio && $record->exists)) {
                        $set('codigo', filled($state) ? Colegio::codigoPara($state) : null);
                    }
                }),
            TextInput::make('codigo')
                ->label('Código')
                ->helperText('Se arma solo con el nombre: UE + iniciales (UEHM).')
                ->disabled()
                ->dehydrated(false),
        ];
    }
}
