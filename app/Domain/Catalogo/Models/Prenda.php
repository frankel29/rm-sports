<?php

/*
 * Archivo: app/Domain/Catalogo/Models/Prenda.php
 *
 * Tipo de prenda (Chompa, Pantalón, Camiseta, Saco de lana, Exterior...).
 * Tabla: prendas. Catálogo compartido entre líneas.
 * Qué hace: arma su código en palabras (SACO_LANA); no se borra si ya la usa
 * algún producto o tarifa de mano de obra.
 * Lo usa: Modelo, TarifaManoObra, PrendaResource y el nombre que ve la familia
 * en todas las pantallas ("Exterior", "Camiseta").
 * BUG-08 (2026-12-22): se puede editar, pero la página Editar avisa si
 * también lo usa la otra línea.
 */

namespace App\Domain\Catalogo\Models;

use App\Domain\Catalogo\Enums\CategoriaPrenda;
use App\Domain\Costeo\Models\TarifaManoObra;
use App\Support\Codigo;
use App\Support\Concerns\GeneraCodigo;
use App\Support\Concerns\SeBorraSoloSinUso;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prenda extends Model
{
    use GeneraCodigo;
    use SeBorraSoloSinUso;

    protected $fillable = [
        'nombre',
        'categoria',
        'notas',
    ];

    /** "Saco de lana" → SACO_LANA. */
    public function codigoBase(): string
    {
        return Codigo::segmento($this->nombre);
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
            'categoria' => CategoriaPrenda::class,
        ];
    }

    public function modelos(): HasMany
    {
        return $this->hasMany(Modelo::class);
    }

    public function tarifasManoObra(): HasMany
    {
        return $this->hasMany(TarifaManoObra::class);
    }

    public function motivoParaNoBorrar(): ?string
    {
        return $this->modelos()->withoutGlobalScopes()->exists() || $this->tarifasManoObra()->withoutGlobalScopes()->exists()
            ? 'Este tipo de prenda ya se usa en productos o tarifas.'
            : null;
    }
}
