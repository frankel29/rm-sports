<?php

/*
 * Archivo: app/Domain/Catalogo/Models/Talla.php
 *
 * Etiqueta de talla compartida (28, 34, 4-6, S...). Tabla: tallas.
 * Qué hace: solo código, orden (para ordenar y para los rangos) y tipo. La "40"
 * del exterior y la del saco son la misma fila.
 * Lo usa: Sku, SkuGeneratorService, precios de conjunto por talla, BOM por talla.
 * BUG-08 (2026-12-22): se puede editar, pero la página Editar avisa si
 * también lo usa la otra línea.
 */

namespace App\Domain\Catalogo\Models;

use App\Domain\Catalogo\Enums\TipoTalla;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una talla es solo una etiqueta compartida: la "40" del exterior y la del
 * saco son la misma fila. Lo que se cuenta y se vende es producto × talla
 * (Sku), y el "de cuánto en cuánto" es del producto.
 */
class Talla extends Model
{
    protected $fillable = [
        'codigo',
        'orden',
        'tipo',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoTalla::class,
        ];
    }

    public function skus(): HasMany
    {
        return $this->hasMany(Sku::class);
    }
}
