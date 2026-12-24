<?php

/*
 * Archivo: app/Domain/Catalogo/Models/ModeloParte.php
 *
 * Parte de un producto que se guarda en una sola funda: el exterior está hecho
 * de chompa + pantalón. Tabla: modelo_partes (modelo_id = el exterior,
 * parte_modelo_id = la chompa o el pantalón).
 * Qué hace: solo la relación; vender una parte sola "desarma" el exterior
 * (ver PiezasSueltasService). No se filtra por línea.
 * Lo usa: PartesRelationManager, Conjuntos, CatalogoVentaService,
 * PiezasSueltasService.
 */

namespace App\Domain\Catalogo\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una parte de un producto que se guarda junto: la chompa del exterior.
 */
class ModeloParte extends Model
{
    protected $table = 'modelo_partes';

    protected $fillable = [
        'modelo_id',
        'parte_modelo_id',
    ];

    public function modelo(): BelongsTo
    {
        return $this->belongsTo(Modelo::class);
    }

    public function parte(): BelongsTo
    {
        return $this->belongsTo(Modelo::class, 'parte_modelo_id');
    }
}
