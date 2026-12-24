<?php

/*
 * Archivo: app/Domain/Materiales/Models/CostoCompra.php
 *
 * Costo de compra con vigencia de un producto COMPRADO (por talla o para
 * todas), con proveedor y línea. Tabla: costos_compra. Se filtra por línea.
 * Lo usa: CostoCompraService y CostosCompraRelationManager.
 * Corregido BUG-03 (2026-12-22): no se edita; lo nuevo cierra la vigencia
 * anterior y solo se borra un error de hoy (BorrarErrorDeHoy).
 */

namespace App\Domain\Materiales\Models;

use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Talla;
use App\Support\Concerns\FiltraPorResponsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CostoCompra extends Model
{
    use FiltraPorResponsable;

    /**
     * REV-07: se lee siempre desde su producto, que ya está filtrado por
     * línea. Si se corrige la línea de un producto (GL → RM), su precio sigue
     * viéndose y el nuevo cierra al anterior. La escritura sigue forzada a la
     * línea del usuario.
     */
    protected static function filtraLectura(): bool
    {
        return false;
    }

    protected $table = 'costos_compra';

    protected $fillable = [
        'modelo_id',
        'talla_id',
        'costo',
        'proveedor_id',
        'vigente_desde',
        'vigente_hasta',
        'responsable_id',
        'origen',
        'notas',
    ];

    protected function casts(): array
    {
        return [
            'costo' => 'decimal:4',
            'vigente_desde' => 'date',
            'vigente_hasta' => 'date',
        ];
    }

    public function modelo(): BelongsTo
    {
        return $this->belongsTo(Modelo::class);
    }

    public function talla(): BelongsTo
    {
        return $this->belongsTo(Talla::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }
}
