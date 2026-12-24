<?php

/*
 * Archivo: app/Domain/Catalogo/Models/Sku.php
 *
 * Talla de un producto (SKU = producto × talla, la unidad que se cuenta y se
 * vende; regla 1). Tabla: skus.
 * Qué hace: arma su código PRODUCTO-TALLA (UEHM-CHOMPA-34); tiene movimientos
 * de inventario y precios. No tiene columna de línea: se filtra por la línea
 * de su producto con un scope propio (solo modelos de la línea del usuario).
 * No se borra si ya tiene movimientos, ventas, cambios o demanda anotada.
 */

namespace App\Domain\Catalogo\Models;

use App\Domain\Inventario\Models\MovimientoInventario;
use App\Support\AlcanceResponsable;
use App\Support\Codigo;
use App\Support\Concerns\GeneraCodigo;
use App\Support\Concerns\SeBorraSoloSinUso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

class Sku extends Model
{
    use GeneraCodigo;
    use SeBorraSoloSinUso;

    protected $fillable = [
        'modelo_id',
        'talla_id',
        'activo',
    ];

    /** PRODUCTO-TALLA (UEHM-CHOMPA-34, UEHM-MEDIAS-4_6). */
    public function codigoBase(): string
    {
        return Codigo::unir(
            Modelo::query()->withoutGlobalScopes()->whereKey($this->modelo_id)->value('codigo'),
            Codigo::segmento(Talla::query()->whereKey($this->talla_id)->value('codigo')),
        );
    }

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /**
     * El SKU no tiene columna "responsable_id" propia: la hereda de su
     * Modelo. Se filtra por esa relación en lugar de usar el trait
     * FiltraPorResponsable (pensado para columnas propias).
     */
    protected static function booted(): void
    {
        static::addGlobalScope('responsable', function (Builder $query) {
            if (AlcanceResponsable::activo()) {
                $query->whereHas(
                    'modelo',
                    fn (Builder $q) => $q->where('responsable_id', AlcanceResponsable::idActual()),
                );
            }
        });
    }

    public function modelo(): BelongsTo
    {
        return $this->belongsTo(Modelo::class);
    }

    public function talla(): BelongsTo
    {
        return $this->belongsTo(Talla::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class);
    }

    public function preciosVenta(): MorphMany
    {
        return $this->morphMany(PrecioVenta::class, 'vendible');
    }

    public function motivoParaNoBorrar(): ?string
    {
        $usada = $this->movimientos()->exists()
            || DB::table('venta_lineas')->where('sku_id', $this->id)->exists()
            || DB::table('cambios_talla')->where('sku_devuelto_id', $this->id)->orWhere('sku_entregado_id', $this->id)->exists()
            || DB::table('demandas_no_atendidas')->where('sku_id', $this->id)->exists();

        return $usada ? 'Esta talla ya tiene ventas o inventario: desactívala en vez de borrarla.' : null;
    }

    protected function borrarDependientes(): void
    {
        $this->preciosVenta()->withoutGlobalScopes()->delete();
    }
}
