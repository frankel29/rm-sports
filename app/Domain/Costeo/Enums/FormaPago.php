<?php

/*
 * Archivo: app/Domain/Costeo/Enums/FormaPago.php
 *
 * Forma de pago de la mano de obra: POR_PRENDA o SUELDO_MENSUAL (regla 5).
 * Lo usa: TarifaManoObra y su formulario.
 */

namespace App\Domain\Costeo\Enums;

use Filament\Support\Contracts\HasLabel;

enum FormaPago: string implements HasLabel
{
    case POR_PRENDA = 'POR_PRENDA';
    case SUELDO_MENSUAL = 'SUELDO_MENSUAL';

    public function getLabel(): string
    {
        return match ($this) {
            self::POR_PRENDA => 'Por prenda',
            self::SUELDO_MENSUAL => 'Sueldo mensual',
        };
    }
}
