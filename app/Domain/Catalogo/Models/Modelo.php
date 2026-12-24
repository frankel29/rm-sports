<?php

/*
 * Archivo: app/Domain/Catalogo/Models/Modelo.php
 *
 * Producto (en pantalla: "producto"; en código: modelo = colegio × prenda
 * [× color/género]). Tabla: modelos.
 * Qué hace: guarda colegio, tipo de prenda, si se fabrica o se compra,
 * proveedor, línea RM/GL, rango de tallas y "de cuánto en cuánto"; arma su
 * código (UEHM-CHOMPA); tiene tallas (Sku), materiales (BOM), costos de compra
 * y, si se guarda en una funda con varias piezas (exterior), sus partes.
 * Se filtra por la línea del usuario (FiltraPorResponsable) y no se borra si ya
 * tiene ventas, inventario, historial o es parte de un conjunto.
 * Corregido BUG-01 (2026-12-22): los exteriores también aparecen en
 * Productos, marcados "Conjunto en una funda".
 * Corregido BUG-02 (2026-12-22): el stock suma todos los movimientos de la
 * talla, sin importar la línea guardada en cada uno.
 */

namespace App\Domain\Catalogo\Models;

use App\Domain\Catalogo\Enums\Genero;
use App\Domain\Catalogo\Enums\TipoAbastecimiento;
use App\Domain\Materiales\Models\BomLinea;
use App\Domain\Materiales\Models\CostoCompra;
use App\Domain\Materiales\Models\Proveedor;
use App\Support\Codigo;
use App\Support\Concerns\FiltraPorResponsable;
use App\Support\Concerns\GeneraCodigo;
use App\Support\Concerns\SeBorraSoloSinUso;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Modelo extends Model
{
    use FiltraPorResponsable;
    use GeneraCodigo;
    use SeBorraSoloSinUso;

    protected $fillable = [
        'colegio_id',
        'prenda_id',
        'genero',
        'color',
        'tipo_abastecimiento',
        'proveedor_id',
        'responsable_id',
        'talla_desde_id',
        'talla_hasta_id',
        'talla_paso',
        'activo',
        'revision',
        'notas',
    ];

    /**
     * COLEGIO-PRENDA (UEHM-CHOMPA). Color y género solo cuando distinguen dos
     * productos de la misma prenda: UEHM-CAMISA-BLANCO-MUJER.
     */
    public function codigoBase(): string
    {
        $genero = $this->genero instanceof Genero ? $this->genero : Genero::tryFrom((string) $this->genero);

        return Codigo::unir(
            Colegio::query()->whereKey($this->colegio_id)->value('codigo'),
            Prenda::query()->whereKey($this->prenda_id)->value('codigo'),
            Codigo::segmento($this->color),
            $genero && $genero !== Genero::UNISEX ? $genero->value : null,
        );
    }

    protected function casts(): array
    {
        return [
            'genero' => Genero::class,
            'tipo_abastecimiento' => TipoAbastecimiento::class,
            'activo' => 'boolean',
            'talla_paso' => 'integer',
        ];
    }

    public function colegio(): BelongsTo
    {
        return $this->belongsTo(Colegio::class);
    }

    public function prenda(): BelongsTo
    {
        return $this->belongsTo(Prenda::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }

    public function tallaDesde(): BelongsTo
    {
        return $this->belongsTo(Talla::class, 'talla_desde_id');
    }

    public function tallaHasta(): BelongsTo
    {
        return $this->belongsTo(Talla::class, 'talla_hasta_id');
    }

    public function skus(): HasMany
    {
        return $this->hasMany(Sku::class);
    }

    public function bomLineas(): HasMany
    {
        return $this->hasMany(BomLinea::class);
    }

    public function costosCompra(): HasMany
    {
        return $this->hasMany(CostoCompra::class);
    }

    /**
     * Las partes de un producto que se guarda junto (chompa y pantalón del
     * exterior). Vacío en un producto simple.
     */
    public function partes(): HasMany
    {
        return $this->hasMany(ModeloParte::class);
    }

    public function esFabricado(): bool
    {
        return $this->tipo_abastecimiento === TipoAbastecimiento::FABRICADO;
    }

    public function esComprado(): bool
    {
        return $this->tipo_abastecimiento === TipoAbastecimiento::COMPRADO;
    }

    public function motivoParaNoBorrar(): ?string
    {
        if ($this->skus()->withoutGlobalScopes()->get()->contains(fn (Sku $sku) => $sku->motivoParaNoBorrar() !== null)) {
            return 'Este producto ya tiene ventas o inventario: desactívalo en vez de borrarlo.';
        }

        if (DB::table('kit_componentes')->where('modelo_id', $this->id)->exists()) {
            return 'Este producto es parte de un conjunto: quítalo del conjunto primero.';
        }

        if (DB::table('modelo_partes')->where('parte_modelo_id', $this->id)->exists()) {
            return 'Este producto es una parte de otro (la chompa del exterior): quítalo de sus partes primero.';
        }

        $conHistorial = DB::table('demandas_no_atendidas')->where('modelo_id', $this->id)->exists()
            || $this->bomLineas()->exists()
            || $this->costosCompra()->exists();

        return $conHistorial ? 'Este producto ya tiene historial (materiales, costos o pedidos sin atender): desactívalo.' : null;
    }

    protected function borrarDependientes(): void
    {
        $this->skus()->withoutGlobalScopes()->get()->each->delete();
    }
}
