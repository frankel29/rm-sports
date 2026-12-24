<?php

/*
 * Archivo: app/Domain/Materiales/Enums/UnidadMaterial.php
 *
 * Unidad de un material: metros, unidad, kilogramos, rollo o cono.
 * Lo usa: Material, BomLinea y el kardex de materiales.
 */

namespace App\Domain\Materiales\Enums;

use Filament\Support\Contracts\HasLabel;

enum UnidadMaterial: string implements HasLabel
{
    case M = 'M';
    case UNIDAD = 'UNIDAD';
    case KG = 'KG';
    case ROLLO = 'ROLLO';
    case CONO = 'CONO';

    public function getLabel(): string
    {
        return match ($this) {
            self::M => 'Metros',
            self::UNIDAD => 'Unidad',
            self::KG => 'Kilogramos',
            self::ROLLO => 'Rollo',
            self::CONO => 'Cono',
        };
    }
}
