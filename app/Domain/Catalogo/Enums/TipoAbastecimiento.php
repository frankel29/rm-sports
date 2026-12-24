<?php

/*
 * Archivo: app/Domain/Catalogo/Enums/TipoAbastecimiento.php
 *
 * Cómo se consigue un producto: FABRICADO (tiene BOM y se confecciona) o
 * COMPRADO (reventa, entra por compra a proveedor). Regla 2 de CLAUDE.md.
 * Lo usa: Modelo, BomService, CostoCompraService, InventarioService
 * (registrarIngreso decide PRODUCCION o COMPRA) y las pestañas del producto.
 */

namespace App\Domain\Catalogo\Enums;

use Filament\Support\Contracts\HasLabel;

enum TipoAbastecimiento: string implements HasLabel
{
    case FABRICADO = 'FABRICADO';
    case COMPRADO = 'COMPRADO';

    public function getLabel(): string
    {
        return match ($this) {
            self::FABRICADO => 'Fabricado',
            self::COMPRADO => 'Comprado (reventa)',
        };
    }
}
