<?php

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
