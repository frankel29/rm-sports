<?php

/*
 * Archivo: app/Domain/Catalogo/Models/Kit.php
 *
 * Conjunto "en fundas separadas" (interior, terno jean). Tabla: kits.
 * Qué hace: agrupa productos que tienen funda propia y se venden juntos o
 * sueltos. No tiene stock propio (regla 3): su disponibilidad es el mínimo de
 * sus piezas. Tiene línea dueña (responsable_id), precios propios por talla y
 * código COLEGIO-NOMBRE (UEHM-INTERIOR). Se filtra por línea
 * (FiltraPorResponsable). No se borra si ya se vendió.
 * Lo usa: KitResource, Conjuntos, CatalogoVentaService, VentaService.
 */

namespace App\Domain\Catalogo\Models;

use App\Support\Codigo;
use App\Support\Concerns\FiltraPorResponsable;
use App\Support\Concerns\GeneraCodigo;
use App\Support\Concerns\SeBorraSoloSinUso;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

class Kit extends Model
{
    use FiltraPorResponsable;
    use GeneraCodigo;
    use SeBorraSoloSinUso;

    protected $fillable = [
        'colegio_id',
        'nombre',
        'responsable_id',
        'activo',
        'notas',
    ];

    /**
     * COLEGIO-NOMBRE (UEHM-INTERIOR). El nombre puede traer el del colegio
     * ("Interior Unidad Educativa Hermano Miguel"): no se repite en el código.
     */
    public function codigoBase(): string
    {
        $colegio = Colegio::query()->find($this->colegio_id);
        $nombre = $colegio ? str_ireplace($colegio->nombre, '', (string) $this->nombre) : $this->nombre;

        return Codigo::unir($colegio?->codigo, Codigo::segmento($nombre));
    }

    /**
     * "Chompa_deportiva" se muestra (y se vuelve a guardar) como "Chompa
     * deportiva": la familia no tiene que cuidar cómo lo escribe. El código
     * no cambia (trata "_" y espacio igual).
     */
    protected function nombre(): Attribute
    {
        return Attribute::get(fn (?string $valor) => $valor === null ? null : trim(preg_replace('/\s+/', ' ', str_replace('_', ' ', $valor))));
    }

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function colegio(): BelongsTo
    {
        return $this->belongsTo(Colegio::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }

    public function componentes(): HasMany
    {
        return $this->hasMany(KitComponente::class);
    }

    public function preciosVenta(): MorphMany
    {
        return $this->morphMany(PrecioVenta::class, 'vendible');
    }

    public function motivoParaNoBorrar(): ?string
    {
        return DB::table('venta_lineas')->where('kit_id', $this->id)->exists()
            ? 'Este conjunto ya se vendió: desactívalo en vez de borrarlo.'
            : null;
    }

    protected function borrarDependientes(): void
    {
        $this->componentes->each(fn (KitComponente $componente) => $componente->preciosVenta()->withoutGlobalScopes()->delete());
        $this->preciosVenta()->withoutGlobalScopes()->delete();
    }
}
