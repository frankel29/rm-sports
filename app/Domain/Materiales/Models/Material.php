<?php

/*
 * Archivo: app/Domain/Materiales/Models/Material.php
 *
 * Material (tela, insumo, prenda base). Tabla: materiales.
 * Qué hace: nombre, tipo, unidad, composición, color, ancho y línea; arma su
 * código TIPO-NOMBRE-COLOR (TELA-GABARDINA-AZUL); tiene precios y movimientos.
 * Se filtra por línea.
 * Corregido BUG-06 (2026-12-22): un material con historial no se borra; se
 * explica que se desactive.
 */

namespace App\Domain\Materiales\Models;

use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Inventario\Models\MovimientoMaterial;
use App\Domain\Materiales\Enums\TipoMaterial;
use App\Domain\Materiales\Enums\UnidadMaterial;
use App\Support\Codigo;
use App\Support\Concerns\FiltraPorResponsable;
use App\Support\Concerns\GeneraCodigo;
use App\Support\Concerns\SeBorraSoloSinUso;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Material extends Model
{
    use FiltraPorResponsable;
    use GeneraCodigo;
    use SeBorraSoloSinUso;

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

    /**
     * Regla 18 (BUG-06): con precios, movimientos o en la lista de materiales
     * de algún producto ya tiene historial; se desactiva en vez de borrarse.
     */
    public function motivoParaNoBorrar(): ?string
    {
        $usado = $this->precios()->exists()
            || $this->movimientos()->withoutGlobalScopes()->exists()
            || DB::table('bom_lineas')->where('material_id', $this->id)->exists();

        return $usado ? 'Este material ya tiene precios, movimientos o se usa en un producto: desactívalo en vez de borrarlo.' : null;
    }
}
