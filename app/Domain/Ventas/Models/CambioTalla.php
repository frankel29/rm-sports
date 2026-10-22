<?php

namespace App\Domain\Ventas\Models;

use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Inventario\Models\MovimientoInventario;
use App\Models\User;
use App\Support\Concerns\FiltraPorResponsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class CambioTalla extends Model
{
    use FiltraPorResponsable;

    protected $table = 'cambios_talla';

    protected $fillable = [
        'caja_id',
        'fecha_hecho',
        'user_id',
        'sku_devuelto_id',
        'sku_entregado_id',
        'responsable_id',
        'cantidad',
        'precio_devuelto',
        'precio_entregado',
        'diferencia_cobrada',
        'nota',
    ];

    protected static function heredaResponsable(): bool
    {
        return true;
    }

    protected function casts(): array
    {
        return [
            'fecha_hecho' => 'date',
            'cantidad' => 'decimal:2',
            'precio_devuelto' => 'decimal:2',
            'precio_entregado' => 'decimal:2',
            'diferencia_cobrada' => 'decimal:2',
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

    public function skuDevuelto(): BelongsTo
    {
        return $this->belongsTo(Sku::class, 'sku_devuelto_id');
    }

    public function skuEntregado(): BelongsTo
    {
        return $this->belongsTo(Sku::class, 'sku_entregado_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }

    public function movimientos(): MorphMany
    {
        return $this->morphMany(MovimientoInventario::class, 'referencia');
    }
}
