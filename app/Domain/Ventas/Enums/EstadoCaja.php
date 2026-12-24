<?php

/*
 * Archivo: app/Domain/Ventas/Enums/EstadoCaja.php
 *
 * Estado de la caja del día: Abierta o Cerrada. Lo usa CajaService.
 */

namespace App\Domain\Ventas\Enums;

use Filament\Support\Contracts\HasLabel;

enum EstadoCaja: string implements HasLabel
{
    case ABIERTA = 'ABIERTA';
    case CERRADA = 'CERRADA';

    public function getLabel(): string
    {
        return match ($this) {
            self::ABIERTA => 'Abierta',
            self::CERRADA => 'Cerrada',
        };
    }
}
