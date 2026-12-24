<?php

/*
 * Archivo: app/Enums/EstadoCuenta.php
 *
 * Estado de una cuenta de usuario: PENDIENTE (se registró sola y espera
 * aprobación), ACTIVA (puede entrar) o INACTIVA (desactivada; no se borra
 * porque sus ventas y movimientos la nombran).
 * Lo usan: User, GestionCuentas, Entrar y la lista de usuarios.
 */

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Solo una cuenta ACTIVA entra. PENDIENTE: se registró sola y espera que el
 * administrador general la apruebe. INACTIVA: ya no trabaja aquí; se
 * desactiva en vez de borrarla porque sus ventas y movimientos la nombran.
 */
enum EstadoCuenta: string implements HasColor, HasLabel
{
    case PENDIENTE = 'PENDIENTE';
    case ACTIVA = 'ACTIVA';
    case INACTIVA = 'INACTIVA';

    public function getLabel(): string
    {
        return match ($this) {
            self::PENDIENTE => 'Pendiente',
            self::ACTIVA => 'Activa',
            self::INACTIVA => 'Inactiva',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PENDIENTE => 'warning',
            self::ACTIVA => 'success',
            self::INACTIVA => 'gray',
        };
    }
}
