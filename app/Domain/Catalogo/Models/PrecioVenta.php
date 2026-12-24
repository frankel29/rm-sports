<?php

/*
 * Archivo: app/Domain/Catalogo/Models/PrecioVenta.php
 *
 * Precio de venta con vigencia. Tabla: precios_venta.
 * Qué hace: un precio de un SKU, de un conjunto (opcionalmente por talla) o de
 * una pieza dentro de un conjunto (relación polimórfica "vendible"). Indica si
 * incluye IVA y a qué línea pertenece. Se filtra por línea.
 * Regla 9: nunca se sobrescribe; un precio nuevo cierra la vigencia del
 * anterior (PrecioVentaService).
 * Corregido BUG-03 (2026-12-22): no se edita; lo nuevo cierra la vigencia
 * anterior y solo se borra un error de hoy (BorrarErrorDeHoy).
 */

namespace App\Domain\Catalogo\Models;

use App\Support\Concerns\FiltraPorResponsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PrecioVenta extends Model
{
    use FiltraPorResponsable;

    /**
     * REV-07: se lee siempre desde su talla, su conjunto o la pieza del conjunto, que ya está filtrado por
     * línea. Si se corrige la línea de un producto (GL → RM), su precio sigue
     * viéndose y el nuevo cierra al anterior. La escritura sigue forzada a la
     * línea del usuario.
     */
    protected static function filtraLectura(): bool
    {
        return false;
    }

    protected $table = 'precios_venta';

    protected $fillable = [
        'vendible_type',
        'vendible_id',
        'talla_id',
        'precio',
        'incluye_iva',
        'vigente_desde',
        'vigente_hasta',
        'responsable_id',
        'origen',
        'notas',
    ];

    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'incluye_iva' => 'boolean',
            'vigente_desde' => 'date',
            'vigente_hasta' => 'date',
        ];
    }

    public function vendible(): MorphTo
    {
        return $this->morphTo();
    }

    /** Solo en precios de conjunto; NULL = todas las tallas. */
    public function talla(): BelongsTo
    {
        return $this->belongsTo(Talla::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }
}
