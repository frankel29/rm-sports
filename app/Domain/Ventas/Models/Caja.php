<?php

/*
 * Archivo: app/Domain/Ventas/Models/Caja.php
 *
 * Caja de un día. Tabla: cajas. Una sola abierta a la vez y una por fecha.
 * Qué hace: quién la abrió y cerró y cuándo; tiene una fila por línea
 * (CajaLinea), sus ventas y sus cambios de talla.
 * Lo usa: CajaService, VentaService, CambioTallaService.
 */

namespace App\Domain\Ventas\Models;

use App\Domain\Ventas\Enums\EstadoCaja;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Caja extends Model
{
    protected $fillable = [
        'fecha',
        'estado',
        'abierta_por',
        'abierta_en',
        'cerrada_por',
        'cerrada_en',
        'nota',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'estado' => EstadoCaja::class,
            'abierta_en' => 'datetime',
            'cerrada_en' => 'datetime',
        ];
    }

    public function lineas(): HasMany
    {
        return $this->hasMany(CajaLinea::class);
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }

    public function cambiosTalla(): HasMany
    {
        return $this->hasMany(CambioTalla::class);
    }

    public function abiertaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'abierta_por');
    }

    public function cerradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrada_por');
    }

    public function estaAbierta(): bool
    {
        return $this->estado === EstadoCaja::ABIERTA;
    }
}
