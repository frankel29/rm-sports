<?php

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
