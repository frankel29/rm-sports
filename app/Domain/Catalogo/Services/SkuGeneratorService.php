<?php

/*
 * Archivo: app/Domain/Catalogo/Services/SkuGeneratorService.php
 *
 * Crea las tallas (SKUs) de un producto.
 * Qué hace: generarParaModelo() crea un SKU por cada talla del rango (o de
 * cuánto en cuánto: 28, 30... 44); es idempotente y crea las tallas numéricas
 * que falten. sincronizarRango() usa el rango guardado en el producto y nunca
 * borra SKUs. talla() busca o crea una talla con su orden.
 * Lo usa: CreateModelo/EditModelo (al guardar), la acción "Crear tallas que
 * falten" y la importación.
 */

namespace App\Domain\Catalogo\Services;

use App\Domain\Catalogo\Enums\TipoTalla;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class SkuGeneratorService
{
    /**
     * Crea (si no existen) los SKUs de un modelo para las tallas entre
     * $tallaDesde y $tallaHasta (inclusive). Idempotente: si un SKU ya existe
     * para esa combinación, se reutiliza.
     *
     * Con $paso ("de cuánto en cuánto") y tallas numéricas, solo esas tallas:
     * 40 a 75 de 5 en 5 = 40, 45… 75, aunque existan la 42 o la 44 de otro
     * producto. Las que falten se crean. Sin $paso, todas las tallas que
     * existen en el rango según su "orden" (sirve para 4-6, S, M…).
     *
     * @return Collection<int, Sku>
     */
    public function generarParaModelo(Modelo $modelo, Talla $tallaDesde, Talla $tallaHasta, ?int $paso = null): Collection
    {
        if ($tallaDesde->orden > $tallaHasta->orden) {
            throw new InvalidArgumentException('La talla desde no puede tener un orden mayor que la talla hasta.');
        }

        $tallas = $paso
            ? $this->tallasDeCuantoEnCuanto($tallaDesde, $tallaHasta, $paso)
            : Talla::query()
                ->whereBetween('orden', [$tallaDesde->orden, $tallaHasta->orden])
                ->orderBy('orden')
                ->get();

        // El código de cada talla lo arma Sku (UEHM-CHOMPA-34).
        return $tallas->map(fn (Talla $talla) => Sku::query()->firstOrCreate(['modelo_id' => $modelo->id, 'talla_id' => $talla->id]));
    }

    /**
     * Crea los SKUs que falten según el rango talla desde/hasta (y el "de
     * cuánto en cuánto") guardado en el modelo. Nunca borra: si el rango se
     * achica, los SKUs sobrantes quedan (pueden tener movimientos). Devuelve
     * cuántos SKUs nuevos creó.
     */
    public function sincronizarRango(Modelo $modelo): int
    {
        if (! $modelo->talla_desde_id || ! $modelo->talla_hasta_id) {
            return 0;
        }

        $desde = Talla::query()->findOrFail($modelo->talla_desde_id);
        $hasta = Talla::query()->findOrFail($modelo->talla_hasta_id);

        return $this->generarParaModelo($modelo, $desde, $hasta, $modelo->talla_paso)
            ->filter(fn (Sku $sku) => $sku->wasRecentlyCreated)
            ->count();
    }

    /**
     * La talla con ese código; si no existe, se crea. Números y rangos (4-6)
     * se ordenan por su valor; letras (S, M, L) van después.
     */
    public function talla(string $codigo): Talla
    {
        $existente = Talla::query()->where('codigo', $codigo)->first();
        if ($existente) {
            return $existente;
        }

        $numerica = preg_match('/^(\d+)(-\d+)?$/', $codigo, $partes) === 1;

        return Talla::query()->create([
            'codigo' => $codigo,
            'orden' => $numerica ? (int) $partes[1] : 1000 + Talla::query()->count(),
            'tipo' => $numerica ? TipoTalla::NUMERICA : TipoTalla::LETRA,
        ]);
    }

    /**
     * @return Collection<int, Talla>
     */
    private function tallasDeCuantoEnCuanto(Talla $desde, Talla $hasta, int $paso): Collection
    {
        if ($paso < 1 || ! ctype_digit($desde->codigo) || ! ctype_digit($hasta->codigo)) {
            throw new InvalidArgumentException('"De cuánto en cuánto" solo sirve con tallas de un número (28, 40…), no con 4-6 ni letras.');
        }

        return new Collection(array_map(
            fn (int $numero) => $this->talla((string) $numero),
            range((int) $desde->codigo, (int) $hasta->codigo, $paso),
        ));
    }
}
