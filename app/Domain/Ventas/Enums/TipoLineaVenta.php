<?php

/*
 * Archivo: app/Domain/Ventas/Enums/TipoLineaVenta.php
 *
 * Tipo de línea de una venta: PIEZA (producto suelto), CONJUNTO (cabecera del
 * conjunto, no suma dinero) y COMPONENTE (cada pieza del conjunto, con su
 * línea RM/GL y su dinero).
 */

namespace App\Domain\Ventas\Enums;

use Filament\Support\Contracts\HasLabel;

enum TipoLineaVenta: string implements HasLabel
{
    case PIEZA = 'PIEZA';
    case CONJUNTO = 'CONJUNTO';
    case COMPONENTE = 'COMPONENTE';

    public function getLabel(): string
    {
        return match ($this) {
            self::PIEZA => 'Pieza',
            self::CONJUNTO => 'Conjunto',
            self::COMPONENTE => 'Pieza de conjunto',
        };
    }
}
