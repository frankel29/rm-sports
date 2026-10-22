<?php

namespace App\Domain\Ventas\Models;

use App\Domain\Catalogo\Models\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CajaLinea extends Model
{
    protected $fillable = [
        'caja_id',
        'responsable_id',
        'monto_inicial',
        'vendido',
        'esperado',
        'contado',
        'diferencia',
    ];

    protected function casts(): array
    {
        return [
            'monto_inicial' => 'decimal:2',
            'vendido' => 'decimal:2',
            'esperado' => 'decimal:2',
            'contado' => 'decimal:2',
            'diferencia' => 'decimal:2',
        ];
    }

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }
}
