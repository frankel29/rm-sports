<?php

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
