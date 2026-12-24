<?php

/*
 * Archivo: app/Filament/Resources/TarifaManoObras/Schemas/TarifaManoObraForm.php
 *
 * Formulario de tarifa de mano de obra: tipo de prenda, operación, forma de
 * pago, valor, línea y vigente desde.
 * La vigencia hasta la pone el sistema al registrar la siguiente (BUG-03
 * corregido).
 */

namespace App\Filament\Resources\TarifaManoObras\Schemas;

use App\Domain\Costeo\Enums\FormaPago;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class TarifaManoObraForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('prenda_id')
                    ->label('Prenda')
                    ->relationship('prenda', 'nombre')
                    ->searchable()
                    ->required(),
                TextInput::make('operacion')
                    ->label('Operación')
                    ->required(),
                Select::make('forma_pago')
                    ->label('Forma de pago')
                    ->options(FormaPago::class)
                    ->required(),
                TextInput::make('valor')
                    ->label('Valor')
                    ->numeric()
                    ->required(),
                Select::make('responsable_id')
                    ->label('Línea')
                    ->relationship('responsable', 'codigo')
                    ->required(),
                DatePicker::make('vigente_desde')
                    ->label('Vigente desde')
                    ->required(),
                Textarea::make('notas')
                    ->label('Notas')
                    ->columnSpanFull(),
            ]);
    }
}
