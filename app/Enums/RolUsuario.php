<?php

/*
 * Archivo: app/Enums/RolUsuario.php
 *
 * Roles de usuario: ADMIN (panel de administración y venta), VENDEDOR (solo la
 * pantalla de venta) y TALLER (registro de lotes, todavía no existe: no puede
 * entrar). Un usuario puede tener varios roles.
 * Ojo: "administrador RM" = rol ADMIN + línea RM asignada en el usuario; sin
 * línea es administrador general.
 */

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum RolUsuario: string implements HasLabel
{
    case ADMIN = 'ADMIN';
    case VENDEDOR = 'VENDEDOR';
    case TALLER = 'TALLER';

    public function getLabel(): string
    {
        return match ($this) {
            self::ADMIN => 'Administrador',
            self::VENDEDOR => 'Vendedor',
            self::TALLER => 'Taller',
        };
    }
}
