<?php

/*
 * Archivo: app/Domain/Materiales/Models/PrecioMaterial.php
 *
 * Precio de un material con vigencia y proveedor. Tabla: precios_material.
 * Lo usa: PrecioMaterialService, BomService (costo de materiales) y la pestaña
 * Precios del material.
 * Corregido BUG-03 (2026-12-22): no se edita; lo nuevo cierra la vigencia
 * anterior y solo se borra un error de hoy (BorrarErrorDeHoy).
 */

namespace App\Domain\Materiales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrecioMaterial extends Model
{
    protected $table = 'precios_material';

    protected $fillable = [
        'material_id',
        'precio',
        'proveedor_id',
        'vigente_desde',
        'vigente_hasta',
        'origen',
        'notas',
    ];

    protected function casts(): array
    {
        return [
            'precio' => 'decimal:4',
            'vigente_desde' => 'date',
            'vigente_hasta' => 'date',
        ];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }
}
