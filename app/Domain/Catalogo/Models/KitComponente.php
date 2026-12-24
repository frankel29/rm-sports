<?php

/*
 * Archivo: app/Domain/Catalogo/Models/KitComponente.php
 *
 * Una pieza de un conjunto en fundas separadas (camiseta, pantaloneta, medias
 * del interior), con su cantidad. Tabla: kit_componentes.
 * Qué hace: además puede tener un precio fijo "dentro del conjunto" (lo que
 * cobra la línea de la pieza, ej. medias GL a $1,50 en el interior de RM).
 * Lo usa: KitForm (repeater), PreciosEnConjuntoRelationManager, VentaService y
 * CatalogoVentaService.
 */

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
