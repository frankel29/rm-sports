<?php

/*
 * Archivo: app/Support/CatalogoCompartido.php
 *
 * Saber si una talla, un tipo de prenda o un colegio también lo usa la otra
 * línea (BUG-08).
 * Qué hace: aviso() devuelve el texto del aviso o null. Para un admin de
 * línea avisa si lo usan productos de otra línea; para el administrador
 * general, si lo usan las dos. Decisión 2026-12-22: se puede editar igual;
 * solo se avisa (no debería pasar, el aviso es la contingencia).
 * Lo usa: el trait AvisaSiEsCompartido de las páginas de edición.
 */

namespace App\Support;

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Talla;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class CatalogoCompartido
{
    public static function aviso(Model $registro): ?string
    {
        $lineas = static::lineasQueLoUsan($registro);
        $mia = AlcanceResponsable::idActual();

        $otras = $mia === null
            ? ($lineas->count() >= 2 ? $lineas : collect())
            : $lineas->except($mia);

        if ($otras->isEmpty()) {
            return null;
        }

        $que = match (true) {
            $registro instanceof Talla => 'Esta talla',
            $registro instanceof Prenda => 'Este tipo de prenda',
            default => 'Este colegio',
        };

        return "{$que} también lo usa la línea {$otras->join(' y ')}. Si lo cambias, cambia también para ellos.";
    }

    /**
     * responsable_id => código de las líneas cuyos productos (o conjuntos)
     * usan el registro, sin el filtro de línea del usuario.
     *
     * @return Collection<int, string>
     */
    public static function lineasQueLoUsan(Model $registro): Collection
    {
        $productos = Modelo::query()->withoutGlobalScopes();

        $ids = match (true) {
            $registro instanceof Talla => $productos->whereHas('skus', fn ($q) => $q->withoutGlobalScopes()->where('talla_id', $registro->getKey()))->pluck('responsable_id'),
            $registro instanceof Prenda => $productos->where('prenda_id', $registro->getKey())->pluck('responsable_id'),
            $registro instanceof Colegio => $productos->where('colegio_id', $registro->getKey())->pluck('responsable_id')
                ->merge(Kit::query()->withoutGlobalScopes()->where('colegio_id', $registro->getKey())->pluck('responsable_id')),
            default => collect(),
        };

        return AlcanceResponsable::ignorar(fn () => Responsable::query()
            ->whereIn('id', $ids->unique())
            ->orderBy('codigo')
            ->pluck('codigo', 'id'));
    }
}
