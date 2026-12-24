<?php

/*
 * Archivo: app/Filament/Forms/CampoCodigo.php
 *
 * Campo de formulario "Código": se muestra deshabilitado y no se envía (el
 * código lo arma el sistema, regla 17). Lo usan los formularios de producto,
 * conjunto y talla de producto.
 */

namespace App\Filament\Forms;

use Filament\Forms\Components\TextInput;

/**
 * El código lo arma el sistema (App\Support\Codigo): se muestra pero no se
 * escribe ni se envía.
 */
class CampoCodigo
{
    public static function make(): TextInput
    {
        return TextInput::make('codigo')
            ->label('Código')
            ->placeholder('Se arma solo al guardar')
            ->disabled()
            ->dehydrated(false);
    }
}
