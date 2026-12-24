<?php

/*
 * Archivo: app/Domain/Materiales/Models/Proveedor.php
 *
 * Proveedor de telas, insumos o productos de reventa. Tabla: proveedores.
 * Qué hace: nombre, RUC, teléfono, qué provee y línea (puede ser compartido,
 * sin línea); código en palabras (TEXTILES_PAZ). Se filtra por línea.
 */

namespace App\Domain\Materiales\Models;

use App\Domain\Catalogo\Models\Responsable;
use App\Support\Codigo;
use App\Support\Concerns\FiltraPorResponsable;
use App\Support\Concerns\GeneraCodigo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Proveedor extends Model
{
    use FiltraPorResponsable;
    use GeneraCodigo;

    protected $table = 'proveedores';

    protected $fillable = [
        'nombre',
        'ruc',
        'telefono',
        'que_provee',
        'responsable_id',
        'activo',
        'notas',
    ];

    /** "Textiles La Paz" → TEXTILES_PAZ. */
    public function codigoBase(): string
    {
        return Codigo::segmento($this->nombre);
    }

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }
}
