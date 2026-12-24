<?php

/*
 * Archivo: app/Domain/Catalogo/Models/ConfiguracionIva.php
 *
 * Porcentaje de IVA con vigencia (vigente_desde / vigente_hasta). Regla 13.
 * Tabla: configuraciones_iva. Sin lógica propia: la vigencia la maneja
 * ConfiguracionIvaService.
 * Lo usa: PrecioVentaService::calcularConIva() cuando un precio no incluye IVA.
 */

namespace App\Domain\Catalogo\Models;

use Illuminate\Database\Eloquent\Model;

class ConfiguracionIva extends Model
{
    protected $table = 'configuraciones_iva';

    protected $fillable = [
        'porcentaje',
        'vigente_desde',
        'vigente_hasta',
    ];

    protected function casts(): array
    {
        return [
            'porcentaje' => 'decimal:2',
            'vigente_desde' => 'date',
            'vigente_hasta' => 'date',
        ];
    }
}
