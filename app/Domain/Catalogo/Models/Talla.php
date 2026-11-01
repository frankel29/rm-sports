<?php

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
