<?php

/*
 * Archivo: app/Domain/Catalogo/Enums/Genero.php
 *
 * Género de un producto: Hombre, Mujer o Unisex.
 * Qué hace: valores fijos con su texto en español. Unisex no se escribe en el
 * código del producto; Hombre/Mujer sí (UEHM-CAMISA-MUJER).
 * Lo usa: Modelo (columna genero) y ModeloForm.
 */

namespace App\Domain\Catalogo\Enums;

use Filament\Support\Contracts\HasLabel;

enum Genero: string implements HasLabel
{
    case HOMBRE = 'HOMBRE';
    case MUJER = 'MUJER';
    case UNISEX = 'UNISEX';

    public function getLabel(): string
    {
        return match ($this) {
            self::HOMBRE => 'Hombre',
            self::MUJER => 'Mujer',
            self::UNISEX => 'Unisex',
        };
    }
}
