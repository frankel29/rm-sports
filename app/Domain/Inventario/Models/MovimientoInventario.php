<?php

/*
 * Archivo: app/Domain/Inventario/Models/MovimientoInventario.php
 *
 * Movimiento del kardex de productos (SKU). Tabla: movimientos_inventario.
 * Qué hace: cada entrada o salida con tipo, cantidad (+/-), fecha del hecho,
 * usuario, ubicación, origen, referencia (venta, cambio) y, si es reverso, a
 * qué movimiento revierte. Inmutable (EsInmutable). El stock = suma de
 * cantidades. Su línea la copia el servicio desde el producto al registrarlo.
 * Corregido BUG-02 (2026-12-22): el stock suma todos los movimientos de la
 * talla, sin importar la línea guardada en cada uno.
 */

namespace App\Domain\Inventario\Models;

use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Inventario\Enums\OrigenRegistro;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Enums\Ubicacion;
use App\Domain\Inventario\Models\Concerns\EsInmutable;
use App\Models\User;
use App\Support\Concerns\FiltraPorResponsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MovimientoInventario extends Model
{
    use EsInmutable;
    use FiltraPorResponsable;

    protected $table = 'movimientos_inventario';

    public const UPDATED_AT = null;

    protected static function heredaResponsable(): bool
    {
        return true;
    }

    /**
     * Se lee siempre desde su talla de producto (Sku, ya filtrado por la línea de su producto): el stock es la suma de TODOS sus
     * movimientos, sin importar la línea guardada en cada uno (BUG-02).
     */
    protected static function filtraLectura(): bool
    {
        return false;
    }

    protected $fillable = [
        'sku_id',
        'tipo',
        'cantidad',
        'costo_unitario',
        'fecha_hecho',
        'referencia_type',
        'referencia_id',
        'responsable_id',
        'ubicacion',
        'origen',
        'user_id',
        'nota',
        'movimiento_reversado_id',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoMovimientoInventario::class,
            'cantidad' => 'decimal:2',
            'costo_unitario' => 'decimal:4',
            'fecha_hecho' => 'date',
            'ubicacion' => Ubicacion::class,
            'origen' => OrigenRegistro::class,
        ];
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(Sku::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function referencia(): MorphTo
    {
        return $this->morphTo();
    }

    public function movimientoReversado(): BelongsTo
    {
        return $this->belongsTo(self::class, 'movimiento_reversado_id');
    }
}
