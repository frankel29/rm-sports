<?php

namespace App\Domain\Ventas\Enums;

use Filament\Support\Contracts\HasLabel;

enum EstadoVenta: string implements HasLabel
{
    case CONFIRMADA = 'CONFIRMADA';
    case ANULADA = 'ANULADA';

    public function getLabel(): string
    {
        return match ($this) {
            self::CONFIRMADA => 'Confirmada',
            self::ANULADA => 'Anulada',
        };
    }
}
