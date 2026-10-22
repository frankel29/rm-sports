<?php

namespace App\Domain\Ventas\Models;

use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Ventas\Enums\Canal;
use App\Models\User;
use App\Support\Concerns\FiltraPorResponsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DemandaNoAtendida extends Model
{
    use FiltraPorResponsable;

    protected $table = 'demandas_no_atendidas';

    protected $fillable = [
        'modelo_id',
        'talla_id',
        'sku_id',
        'responsable_id',
        'cantidad',
        'canal',
        'fecha_hecho',
        'user_id',
        'nota',
    ];

    protected static function heredaResponsable(): bool
    {
        return true;
    }

    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:2',
            'canal' => Canal::class,
            'fecha_hecho' => 'date',
        ];
    }

    public function modelo(): BelongsTo
    {
        return $this->belongsTo(Modelo::class);
    }

    public function talla(): BelongsTo
    {
        return $this->belongsTo(Talla::class);
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(Sku::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
