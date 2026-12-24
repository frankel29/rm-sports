<?php

/*
 * Archivo: app/Domain/Costeo/Models/GastoMensual.php
 *
 * Gasto indirecto mensual (arriendo, luz...) por línea. Tabla: gastos_mensuales.
 * Qué hace: solo datos; servirá para prorratear indirectos en el costeo
 * (todavía no hay cálculo de costo real). Se filtra por línea.
 * Lo usa: GastoMensualResource (menú Costos).
 */

namespace App\Domain\Costeo\Models;

use App\Domain\Catalogo\Models\Responsable;
use App\Support\Concerns\FiltraPorResponsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GastoMensual extends Model
{
    use FiltraPorResponsable;

    protected $table = 'gastos_mensuales';

    protected $fillable = [
        'concepto',
        'monto_mensual',
        'responsable_id',
        'notas',
    ];

    protected function casts(): array
    {
        return [
            'monto_mensual' => 'decimal:2',
        ];
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }
}
