<?php

namespace App\Domain\Catalogo\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class KitComponente extends Model
{
    protected $fillable = [
        'kit_id',
        'modelo_id',
        'cantidad',
    ];

    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:2',
        ];
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(Kit::class);
    }

    public function modelo(): BelongsTo
    {
        return $this->belongsTo(Modelo::class);
    }

    /**
     * Precio fijo de esta pieza cuando se vende dentro del conjunto (ej. las
     * medias de GL valen $1,50 dentro del interior aunque sueltas valgan $2).
     * Lo que recibe la línea de la pieza; la línea dueña se queda con el resto.
     */
    public function preciosVenta(): MorphMany
    {
        return $this->morphMany(PrecioVenta::class, 'vendible');
    }
}
