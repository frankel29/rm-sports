<?php

/*
 * Archivo: app/Domain/Ventas/Services/CatalogoVentaService.php
 *
 * Lo que ve el vendedor en la pantalla de venta.
 * Qué hace: colegios con productos activos; por colegio, sus productos y
 * conjuntos con cada talla, precio (con IVA) y cuántos quedan, piezas que se
 * eligen aparte (medias del interior) y partes vendibles por separado
 * (chompa/pantalón del exterior). Ignora la línea del usuario (vende RM y GL).
 * Guarda el resultado en caché mientras no cambien precios, productos ni
 * movimientos.
 * Corregido BUG-05 (2026-12-22): la versión de la caché ve todos los
 * movimientos.
 */

namespace App\Domain\Ventas\Services;

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\KitComponente;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\ModeloParte;
use App\Domain\Catalogo\Models\PrecioVenta;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Inventario\Models\MovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Support\AlcanceResponsable;
use App\Support\Centavos;
use App\Support\NombreProducto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Lo que ve el vendedor: por colegio, sus productos y conjuntos con cada
 * talla, su precio y cuántos quedan. Ve RM y GL juntos, sin importar la
 * línea del usuario.
 */
class CatalogoVentaService
{
    public function __construct(
        private readonly PrecioVentaService $precios,
        private readonly InventarioService $inventario,
    ) {}

    /**
     * @return Collection<int, Colegio>
     */
    public function colegios(): Collection
    {
        return AlcanceResponsable::ignorar(fn () => Colegio::query()
            ->where('activo', true)
            ->whereHas('modelos', fn ($q) => $q->where('activo', true))
            ->orderBy('nombre')
            ->get());
    }

    /**
     * Productos sueltos y conjuntos del colegio. Cada uno:
     *   clave ('m3' producto, 'k2' conjunto), nombre, linea (RM/GL), es_conjunto,
     *   tallas: [talla_id, talla, precio (null = sin precio), quedan, sku_id],
     *   aparte: piezas del conjunto que se eligen en otra talla (las medias del
     *   interior): [modelo_id, nombre, tallas: [talla_id, talla, quedan]],
     *   partes: si se guarda junto y se puede vender una parte sola (exterior):
     *   [nombre, sku_por_talla: talla_id => sku_id],
     *   entero_por_talla: si es parte de otro (la chompa del exterior), la
     *   talla del producto completo del que sale cuando no hay sueltas.
     *
     * Se guarda en caché mientras no haya ventas, entradas ni precios nuevos:
     * la pantalla lo pide en cada toque.
     *
     * @return array<int, array<string, mixed>>
     */
    public function productos(Colegio $colegio): array
    {
        $version = implode('.', [
            MovimientoInventario::query()->max('id'),
            PrecioVenta::query()->withoutGlobalScopes()->max('updated_at'),
            Modelo::query()->withoutGlobalScopes()->max('updated_at'),
            Kit::query()->withoutGlobalScopes()->max('updated_at'),
            KitComponente::query()->max('updated_at'),
            Sku::query()->withoutGlobalScopes()->max('updated_at'),
            ModeloParte::query()->max('updated_at').'-'.ModeloParte::query()->count(),
        ]);

        return Cache::remember("catalogo-venta.{$colegio->id}.{$version}", now()->addHour(), fn () => $this->armar($colegio));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function armar(Colegio $colegio): array
    {
        return AlcanceResponsable::ignorar(function () use ($colegio) {
            $modelos = Modelo::query()
                ->with(['prenda', 'responsable', 'partes', 'skus' => fn ($q) => $q->where('activo', true)->with('talla')])
                ->where('colegio_id', $colegio->id)
                ->where('activo', true)
                ->get()
                ->keyBy('id');

            $skuIds = $modelos->flatMap->skus->pluck('id');
            $stock = $this->inventario->stockPorSku($skuIds);
            $precios = $this->precios->centavosPorSku($skuIds);

            // parte_modelo_id => modelo completo (la chompa sale del exterior).
            $enteroDe = collect();
            foreach ($modelos as $completo) {
                foreach ($completo->partes as $parte) {
                    $enteroDe[$parte->parte_modelo_id] = $completo;
                }
            }

            // REV-21: dos productos del mismo tipo en el colegio no se ven iguales.
            $nombres = NombreProducto::paraLista($modelos);

            $productos = $modelos->map(fn (Modelo $modelo) => [
                'clave' => 'm'.$modelo->id,
                'nombre' => $nombres[$modelo->id],
                'linea' => $modelo->responsable->codigo,
                'es_conjunto' => false,
                'tallas' => $this->ordenarPorTalla($modelo->skus)->map(fn (Sku $sku) => [
                    'talla_id' => $sku->talla_id,
                    'talla' => $sku->talla->codigo,
                    'precio' => isset($precios[$sku->id]) ? Centavos::aDecimal($precios[$sku->id]) : null,
                    'quedan' => $stock[$sku->id] ?? 0.0,
                    'sku_id' => $sku->id,
                ])->all(),
                'aparte' => [],
                'partes' => $modelo->partes
                    ->filter(fn ($p) => $modelos->has($p->parte_modelo_id))
                    ->map(fn ($p) => [
                        'nombre' => $modelos[$p->parte_modelo_id]->prenda->nombre,
                        'sku_por_talla' => $modelos[$p->parte_modelo_id]->skus->pluck('id', 'talla_id')->all(),
                    ])
                    ->values()
                    ->all(),
                'entero_por_talla' => $enteroDe->has($modelo->id) ? $enteroDe[$modelo->id]->skus->pluck('id', 'talla_id')->all() : [],
                'parte_de' => $enteroDe->has($modelo->id) ? $enteroDe[$modelo->id]->prenda->nombre : null,
            ]);

            $conjuntos = Kit::query()
                ->with(['responsable', 'componentes.modelo.prenda'])
                ->where('colegio_id', $colegio->id)
                ->where('activo', true)
                ->get()
                ->map(fn (Kit $kit) => $this->conjunto($kit, $colegio, $modelos, $stock, $precios))
                ->filter(fn ($conjunto) => $conjunto['tallas'] !== []);

            return $conjuntos->concat($productos->values())
                ->sortBy(fn ($p) => [$p['es_conjunto'] ? 0 : 1, $p['nombre']])
                ->values()
                ->all();
        });
    }

    /**
     * Las tallas de un conjunto son las que tienen todas las piezas de la línea
     * dueña (camiseta y pantaloneta del interior). Las piezas de la otra línea
     * que no vienen en esas tallas (medias 4-6, 6-8...) se eligen aparte.
     *
     * El precio sigue la misma regla que la venta: el del conjunto en esa
     * talla, si no el general del conjunto, si no la suma de sus piezas.
     *
     * @param  Collection<int, Modelo>  $modelos
     * @param  array<int, float>  $stock
     * @param  array<int, int>  $precios
     * @return array<string, mixed>
     */
    private function conjunto(Kit $kit, Colegio $colegio, Collection $modelos, array $stock, array $precios): array
    {
        $componentes = $kit->componentes->filter(fn (KitComponente $c) => $modelos->has($c->modelo_id));

        if ($componentes->count() !== $kit->componentes->count()) {
            return ['tallas' => []]; // alguna pieza está desactivada: no se puede vender
        }

        $propias = $componentes->filter(fn (KitComponente $c) => $c->modelo->responsable_id === $kit->responsable_id);
        $propias = $propias->isEmpty() ? $componentes : $propias;
        $skuDe = fn (KitComponente $c, int $tallaId) => $modelos[$c->modelo_id]->skus->firstWhere('talla_id', $tallaId);

        $tallasComunes = $propias
            ->map(fn (KitComponente $c) => $modelos[$c->modelo_id]->skus->pluck('talla_id')->all())
            ->reduce(fn (?array $comunes, array $tallas) => $comunes === null ? $tallas : array_intersect($comunes, $tallas)) ?? [];

        $aparte = $componentes
            ->reject(fn (KitComponente $c) => $propias->contains($c))
            ->filter(fn (KitComponente $c) => array_diff($tallasComunes, $modelos[$c->modelo_id]->skus->pluck('talla_id')->all()) !== [])
            ->map(fn (KitComponente $c) => [
                'modelo_id' => $c->modelo_id,
                'nombre' => $c->modelo->prenda->nombre,
                'tallas' => $this->ordenarPorTalla($modelos[$c->modelo_id]->skus)->map(fn (Sku $sku) => [
                    'talla_id' => $sku->talla_id,
                    'talla' => $sku->talla->codigo,
                    'quedan' => $stock[$sku->id] ?? 0.0,
                ])->all(),
            ])
            ->values();

        $preciosConjunto = $this->precios->centavosDeConjunto($kit);
        $referencia = $modelos[$propias->first()->modelo_id];

        $tallas = $this->ordenarPorTalla($referencia->skus->whereIn('talla_id', $tallasComunes))
            ->map(function (Sku $sku) use ($componentes, $propias, $aparte, $preciosConjunto, $precios, $stock, $skuDe) {
                $precio = $preciosConjunto[$sku->talla_id] ?? $preciosConjunto[0] ?? $this->sumaDePiezas($componentes, $aparte, $sku->talla_id, $precios, $skuDe);

                return [
                    'talla_id' => $sku->talla_id,
                    'talla' => $sku->talla->codigo,
                    'precio' => $precio === null ? null : Centavos::aDecimal($precio),
                    // Cuántos conjuntos completos se pueden armar con las piezas de la línea dueña.
                    'quedan' => $propias->map(fn (KitComponente $c) => floor(($stock[$skuDe($c, $sku->talla_id)->id] ?? 0) / (float) $c->cantidad))->min(),
                    'sku_id' => null,
                ];
            })->all();

        return [
            'clave' => 'k'.$kit->id,
            'nombre' => $this->nombreConjunto($kit, $colegio),
            'linea' => $kit->responsable->codigo,
            'es_conjunto' => true,
            'tallas' => $tallas,
            'aparte' => $aparte->all(),
            'partes' => [],
            'entero_por_talla' => [],
            'parte_de' => null,
        ];
    }

    /**
     * Sin precio de conjunto, cuesta lo que suman sus piezas (las que van
     * aparte, con su primera talla). Null si a alguna le falta precio.
     *
     * @param  Collection<int, KitComponente>  $componentes
     * @param  Collection<int, array<string, mixed>>  $aparte
     * @param  array<int, int>  $precios
     */
    private function sumaDePiezas(Collection $componentes, Collection $aparte, int $tallaId, array $precios, callable $skuDe): ?int
    {
        $suma = 0;

        foreach ($componentes as $componente) {
            $tallaPieza = $aparte->firstWhere('modelo_id', $componente->modelo_id)['tallas'][0]['talla_id'] ?? $tallaId;
            $precio = $precios[$skuDe($componente, $tallaPieza)?->id] ?? null;

            if ($precio === null) {
                return null;
            }

            $suma += (int) round($precio * (float) $componente->cantidad);
        }

        return $suma;
    }

    /**
     * "Interior Unidad Educativa Hermano Miguel" → "Interior" (los conjuntos
     * cargados antes llevan el nombre del colegio).
     */
    private function nombreConjunto(Kit $kit, Colegio $colegio): string
    {
        $nombre = trim(preg_replace('/\s+/', ' ', str_ireplace($colegio->nombre, '', $kit->nombre)));

        return $nombre !== '' ? $nombre : $kit->nombre;
    }

    /**
     * @param  Collection<int, Sku>  $skus
     * @return Collection<int, Sku>
     */
    private function ordenarPorTalla(Collection $skus): Collection
    {
        return $skus->sortBy(fn (Sku $sku) => $sku->talla->orden)->values();
    }
}
