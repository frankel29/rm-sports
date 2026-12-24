<?php

/*
 * Archivo: app/Domain/Ventas/Models/Venta.php
 *
 * Cabecera de una venta del POS. Tabla: ventas.
 * Qué hace: caja, fecha, vendedor, canal, estado, totales (lista, descuento,
 * total) y datos de anulación. No tiene línea propia: una venta mezcla RM y GL
 * y cada línea la hereda de su producto (regla 14).
 */

namespace App\Domain\Ventas\Models;

use App\Domain\Inventario\Models\MovimientoInventario;
use App\Domain\Ventas\Enums\Canal;
use App\Domain\Ventas\Enums\EstadoVenta;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Una venta mezcla productos de RM y GL: no tiene responsable propio, cada
 * línea lo hereda de su modelo (por eso no usa FiltraPorResponsable).
 */
class Venta extends Model
{
    protected $fillable = [
        'caja_id',
        'fecha_hecho',
        'user_id',
        'canal',
        'estado',
        'total_lista',
        'total_descuento',
        'total',
        'nota',
        'anulada_por',
        'anulada_en',
        'motivo_anulacion',
    ];

    protected function casts(): array
    {
        return [
            'fecha_hecho' => 'date',
            'canal' => Canal::class,
            'estado' => EstadoVenta::class,
            'total_lista' => 'decimal:2',
            'total_descuento' => 'decimal:2',
            'total' => 'decimal:2',
            'anulada_en' => 'datetime',
        ];
    }

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function anuladaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulada_por');
    }

    public function lineas(): HasMany
    {
        return $this->hasMany(VentaLinea::class);
    }

    /** Líneas de primer nivel: piezas sueltas y cabeceras de conjunto. */
    public function lineasPrincipales(): HasMany
    {
        return $this->hasMany(VentaLinea::class)->whereNull('parent_id');
    }

    public function movimientos(): MorphMany
    {
        return $this->morphMany(MovimientoInventario::class, 'referencia');
    }

    public function estaAnulada(): bool
    {
        return $this->estado === EstadoVenta::ANULADA;
    }
}
