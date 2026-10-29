<?php

namespace App\Domain\Materiales\Models;

use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Inventario\Models\MovimientoMaterial;
use App\Domain\Materiales\Enums\TipoMaterial;
use App\Domain\Materiales\Enums\UnidadMaterial;
use App\Support\Codigo;
use App\Support\Concerns\FiltraPorResponsable;
use App\Support\Concerns\GeneraCodigo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    use FiltraPorResponsable;
    use GeneraCodigo;

    protected $table = 'materiales';

    protected $fillable = [
        'nombre',
        'tipo',
        'unidad',
        'composicion',
        'color',
        'ancho_m',
        'responsable_id',
        'activo',
        'notas',
    ];

    /** TIPO-NOMBRE-COLOR (TELA-GABARDINA-AZUL). */
    public function codigoBase(): string
    {
        return static::codigoEstandar($this->tipo?->value ?? (string) $this->tipo, $this->nombre, $this->color);
    }

    /**
     * El código de un material sin crearlo: lo usa el importador para
     * reconocer un material ya cargado.
     */
    public static function codigoEstandar(?string $tipo, ?string $nombre, ?string $color = null): string
    {
        return Codigo::unir(Codigo::segmento($tipo), Codigo::segmento($nombre), Codigo::segmento($color));
    }

    protected function casts(): array
    {
        return [
            'tipo' => TipoMaterial::class,
            'unidad' => UnidadMaterial::class,
            'ancho_m' => 'decimal:2',
            'activo' => 'boolean',
        ];
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }

    public function precios(): HasMany
    {
        return $this->hasMany(PrecioMaterial::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoMaterial::class);
    }
}
