<?php

/*
 * Archivo: app/Domain/Inventario/Models/MovimientoMaterial.php
 *
 * Movimiento del kardex de materiales. Tabla: movimientos_material.
 * Qué hace: igual que MovimientoInventario pero para telas e insumos; cantidad
 * con 4 decimales. Inmutable y filtrado por línea (copiada del material).
 * Lo usa: InventarioMaterialService, MaterialsTable (kardex, conteo, ajuste).
 */

namespace App\Domain\Inventario\Models;

use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Inventario\Enums\OrigenRegistro;
use App\Domain\Inventario\Enums\TipoMovimientoMaterial;
use App\Domain\Inventario\Enums\Ubicacion;
use App\Domain\Inventario\Models\Concerns\EsInmutable;
use App\Domain\Materiales\Models\Material;
use App\Models\User;
use App\Support\Concerns\FiltraPorResponsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MovimientoMaterial extends Model
{
    use EsInmutable;
    use FiltraPorResponsable;

    protected $table = 'movimientos_material';

    public const UPDATED_AT = null;

    protected static function heredaResponsable(): bool
    {
        return true;
    }

    /**
     * Se lee siempre desde su material (ya filtrado por su línea): el stock es la suma de TODOS sus
     * movimientos, sin importar la línea guardada en cada uno (BUG-02).
     */
    protected static function filtraLectura(): bool
    {
        return false;
    }

    protected $fillable = [
        'material_id',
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
            'tipo' => TipoMovimientoMaterial::class,
            'cantidad' => 'decimal:4',
            'costo_unitario' => 'decimal:4',
            'fecha_hecho' => 'date',
            'ubicacion' => Ubicacion::class,
            'origen' => OrigenRegistro::class,
        ];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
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
