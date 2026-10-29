<?php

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
