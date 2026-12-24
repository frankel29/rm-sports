<?php

/*
 * Archivo: app/Filament/Resources/Tallas/Schemas/TallaForm.php
 *
 * Formulario de talla: código, orden (para ordenarlas y para los rangos) y tipo.
 * Avisa que la talla la comparten todos los productos que la usan.
 */

namespace App\Filament\Resources\Tallas\Schemas;

use App\Domain\Catalogo\Enums\TipoTalla;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class TallaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('codigo')
                    ->label('Talla')
                    ->required()
                    ->helperText('La comparten todos los productos que la usan: si la cambias, cambia en todos.'),
                TextInput::make('orden')
                    ->label('Orden')
                    ->required()
                    ->numeric()
                    ->helperText('Solo para mostrarlas de menor a mayor. Para tallas de un número, el mismo número (talla 40 = 40).'),
                Select::make('tipo')
                    ->label('Tipo')
                    ->options(TipoTalla::class)
                    ->required(),
            ]);
    }
}
