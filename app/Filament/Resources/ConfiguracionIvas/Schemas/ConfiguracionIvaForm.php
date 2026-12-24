<?php

/*
 * Archivo: app/Filament/Resources/ConfiguracionIvas/Schemas/ConfiguracionIvaForm.php
 *
 * Formulario de IVA: porcentaje y vigente desde.
 * La vigencia hasta la pone el sistema al registrar el siguiente (BUG-03
 * corregido).
 */

namespace App\Filament\Resources\ConfiguracionIvas\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ConfiguracionIvaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('porcentaje')
                    ->label('Porcentaje de IVA')
                    ->numeric()
                    ->suffix('%')
                    ->required(),
                DatePicker::make('vigente_desde')
                    ->label('Vigente desde')
                    ->required(),
            ]);
    }
}
