<?php

/*
 * Archivo: app/Support/NombreProducto.php
 *
 * Cómo se llama un producto en los botones de la pantalla de venta y en
 * Inventario (REV-21).
 * Qué hace: normalmente solo el tipo de prenda ("Saco"). Si en el mismo
 * colegio hay dos o más productos del mismo tipo, agrega lo que los
 * distingue: el color, el género o ambos ("Saco · celeste", "Saco · mujer").
 * Así la familia no vende el equivocado por ver dos botones iguales.
 */

namespace App\Support;

use App\Domain\Catalogo\Enums\Genero;
use App\Domain\Catalogo\Models\Modelo;
use Illuminate\Support\Collection;

class NombreProducto
{
    /**
     * modelo_id => nombre para mostrar, para productos de UN colegio.
     *
     * @param  Collection<int, Modelo>  $modelos  con la relación prenda cargada
     * @return array<int, string>
     */
    public static function paraLista(Collection $modelos): array
    {
        $nombres = [];

        foreach ($modelos->groupBy(fn (Modelo $m) => mb_strtolower(trim($m->prenda->nombre))) as $mismos) {
            $porColor = $mismos->map(fn (Modelo $m) => self::color($m))->unique()->count() > 1;
            $porGenero = $mismos->map(fn (Modelo $m) => self::genero($m))->unique()->count() > 1;

            foreach ($mismos as $modelo) {
                $partes = [$modelo->prenda->nombre];

                if ($mismos->count() > 1) {
                    if ($porColor && self::color($modelo) !== '') {
                        $partes[] = self::color($modelo);
                    }

                    if ($porGenero && self::genero($modelo) !== '') {
                        $partes[] = self::genero($modelo);
                    }
                }

                $nombres[$modelo->id] = implode(' · ', $partes);
            }
        }

        return $nombres;
    }

    private static function color(Modelo $modelo): string
    {
        return mb_strtolower(trim((string) $modelo->color));
    }

    /** Unisex o sin género no se escribe. */
    private static function genero(Modelo $modelo): string
    {
        $genero = $modelo->genero instanceof Genero ? $modelo->genero : Genero::tryFrom((string) $modelo->genero);

        return $genero && $genero !== Genero::UNISEX ? mb_strtolower($genero->getLabel()) : '';
    }
}
