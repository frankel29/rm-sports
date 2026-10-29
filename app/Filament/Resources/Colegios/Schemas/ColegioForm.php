<?php

namespace App\Filament\Resources\Colegios\Schemas;

use App\Domain\Catalogo\Models\Colegio;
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
