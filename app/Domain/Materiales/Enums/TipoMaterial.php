<?php

/*
 * Archivo: app/Domain/Materiales/Enums/TipoMaterial.php
 *
 * Tipo de material: tela, insumo, prenda base (prenda comprada que se
 * personaliza) u otro. Regla 4. Forma parte del código del material.
 */

namespace App\Domain\Materiales\Enums;

use Filament\Support\Contracts\HasLabel;

enum TipoMaterial: string implements HasLabel
{
    case TELA = 'TELA';
    case INSUMO = 'INSUMO';
    case PRENDA_BASE = 'PRENDA_BASE';
    case OTRO = 'OTRO';

    public function getLabel(): string
    {
        return match ($this) {
            self::TELA => 'Tela',
            self::INSUMO => 'Insumo',
            self::PRENDA_BASE => 'Prenda base',
            self::OTRO => 'Otro',
        };
    }
}
