<?php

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
