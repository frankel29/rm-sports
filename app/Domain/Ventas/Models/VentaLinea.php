<?php

/*
 * Archivo: app/Domain/Ventas/Models/VentaLinea.php
 *
 * Línea de una venta. Tabla: venta_lineas.
 * Qué hace: PIEZA y COMPONENTE llevan el SKU, la línea RM/GL y el dinero real
 * (precio, subtotal, descuento, total); CONJUNTO es solo la cabecera que
 * agrupa sus componentes y no se suma dos veces.
 */

namespace App\Domain\Ventas\Models;

use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Ventas\Enums\TipoLineaVenta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * PIEZA y COMPONENTE llevan el SKU y el dinero real de cada línea de negocio.
 * CONJUNTO es solo la cabecera que agrupa sus COMPONENTE (no se suma dos veces).
 */
class VentaLinea extends Model
{
    protected $fillable = [
        'venta_id',
        'parent_id',
        'tipo',
        'sku_id',
        'kit_id',
        'responsable_id',
        'cantidad',
        'precio_unitario',
        'subtotal',
        'descuento',
        'total',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoLineaVenta::class,
            'cantidad' => 'decimal:2',
            'precio_unitario' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'descuento' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function componentes(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(Sku::class);
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(Kit::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }
}
