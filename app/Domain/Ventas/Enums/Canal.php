<?php

/*
 * Archivo: app/Domain/Ventas/Enums/Canal.php
 *
 * Canal de venta o pedido: Local, WhatsApp, Colegio, Web u Otro (regla 12).
 * Lo usa: Venta y DemandaNoAtendida. Hoy la pantalla de venta siempre usa LOCAL.
 */

namespace App\Domain\Ventas\Enums;

use Filament\Support\Contracts\HasLabel;

enum Canal: string implements HasLabel
{
    case LOCAL = 'LOCAL';
    case WHATSAPP = 'WHATSAPP';
    case COLEGIO = 'COLEGIO';
    case WEB = 'WEB';
    case OTRO = 'OTRO';

    public function getLabel(): string
    {
        return match ($this) {
            self::LOCAL => 'Local',
            self::WHATSAPP => 'WhatsApp',
            self::COLEGIO => 'Colegio',
            self::WEB => 'Web',
            self::OTRO => 'Otro',
        };
    }
}
