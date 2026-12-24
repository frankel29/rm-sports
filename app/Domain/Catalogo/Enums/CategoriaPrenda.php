<?php

/*
 * Archivo: app/Domain/Catalogo/Enums/CategoriaPrenda.php
 *
 * Categoría de un tipo de prenda: Escolar, Deportivo u Otro.
 * Qué hace: lista fija de valores con su texto en español para los formularios.
 * Lo usa: Prenda (columna categoria) y el formulario de alta rápida de prenda.
 */

namespace App\Domain\Catalogo\Enums;

use Filament\Support\Contracts\HasLabel;

enum CategoriaPrenda: string implements HasLabel
{
    case ESCOLAR = 'ESCOLAR';
    case DEPORTIVO = 'DEPORTIVO';
    case OTRO = 'OTRO';

    public function getLabel(): string
    {
        return match ($this) {
            self::ESCOLAR => 'Escolar',
            self::DEPORTIVO => 'Deportivo',
            self::OTRO => 'Otro',
        };
    }
}
