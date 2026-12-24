<?php

/*
 * Archivo: app/Domain/Catalogo/Enums/TipoTalla.php
 *
 * Tipo de talla: NUMERICA (28, 34, 4-6) o LETRA (S, M, L).
 * Lo usa: Talla y SkuGeneratorService::talla() al crear tallas nuevas.
 */

namespace App\Domain\Catalogo\Enums;

use Filament\Support\Contracts\HasLabel;

enum TipoTalla: string implements HasLabel
{
    case NUMERICA = 'NUMERICA';
    case LETRA = 'LETRA';

    public function getLabel(): string
    {
        return match ($this) {
            self::NUMERICA => 'Numérica',
            self::LETRA => 'Letra',
        };
    }
}
