<?php

/*
 * Archivo: app/Domain/Inventario/Services/PiezasSueltasService.php
 *
 * Productos que se guardan en una funda con varias piezas (exterior = chompa +
 * pantalón) y sus piezas sueltas (regla 3).
 * Qué hace:
 *  - enteroDe(): valida que la pieza sea parte de ese producto en esa talla.
 *  - desarmar(): al vender una parte sale 1 exterior y entran sus partes; la
 *    parte vendida sale con la venta y la otra queda suelta.
 *  - armar(): se confeccionó lo que faltaba: salen las sueltas y entra 1 exterior.
 *  - sinSuPar(): lista de piezas sueltas por colegio (métrica de piezas sin par).
 * Corregido BUG-07 (2026-12-23): estaba oculto por BUG-02; las partes de otra
 * línea se cargan sin el filtro.
 */

namespace App\Domain\Inventario\Services;

use App\Domain\Catalogo\Models\ModeloParte;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Models\MovimientoInventario;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Productos que se guardan juntos (el exterior: chompa + pantalón) y sus
 * piezas sueltas:
 *
 * - Desarmar: se vende solo una parte. Sale 1 exterior y entran sus partes
 *   como piezas sueltas; la parte vendida sale enseguida con la venta y las
 *   demás quedan en stock (un pantalón sin su chompa).
 * - Armar: se confecciona la pieza que falta. Salen las piezas sueltas que
 *   había en esa talla y entra 1 exterior.
 */
class PiezasSueltasService
{
    public function __construct(
        private readonly InventarioService $inventario,
    ) {}

    /**
     * La talla de la parte en el producto completo (chompa 34 → exterior 34).
     * Falla si no es parte de ese producto o no existe en esa talla.
     */
    public function enteroDe(Sku $parte, int $enteroSkuId): Sku
    {
        $entero = Sku::query()->withoutGlobalScopes()->with(['modelo.partes', 'talla'])->find($enteroSkuId)
            ?? throw new InvalidArgumentException('No existe el producto que se quiere desarmar.');

        $esParte = $entero->modelo->partes->contains('parte_modelo_id', $parte->modelo_id);

        if (! $esParte || $entero->talla_id !== $parte->talla_id) {
            throw new InvalidArgumentException('Esa pieza no es parte de ese producto en esa talla.');
        }

        return $entero;
    }

    /**
     * Sale $cantidad del producto completo y entran sus partes sueltas en la
     * misma talla (todas, incluida la que se vende: la venta la saca).
     *
     * @return Collection<int, MovimientoInventario>
     */
    public function desarmar(Sku $entero, float $cantidad, User $user, CarbonInterface $fecha, ?Model $referencia = null): Collection
    {
        $movimientos = collect([$this->inventario->registrar($entero, TipoMovimientoInventario::DESARME, -1 * $cantidad, $fecha, $user, $referencia)]);

        foreach ($this->tallasDePartes($entero) as $parte) {
            $movimientos->push($this->inventario->registrar($parte, TipoMovimientoInventario::DESARME, $cantidad, $fecha, $user, $referencia));
        }

        return $movimientos;
    }

    /**
     * Entra 1 producto completo usando las piezas sueltas que hay en esa
     * talla; las que faltan se acaban de confeccionar.
     *
     * @return array{usadas: array<int, string>, confeccionadas: array<int, string>}
     */
    public function armar(Sku $entero, User $user, ?CarbonInterface $fecha = null): array
    {
        $entero->loadMissing('modelo.partes');

        if ($entero->modelo->partes->isEmpty()) {
            throw new InvalidArgumentException('Este producto no tiene partes definidas.');
        }

        $fecha ??= Carbon::today();
        $resultado = ['usadas' => [], 'confeccionadas' => []];

        DB::transaction(function () use ($entero, $user, $fecha, &$resultado) {
            $stock = $this->inventario->stockPorSku($this->tallasDePartes($entero)->pluck('id'));

            foreach ($this->tallasDePartes($entero) as $parte) {
                $nombre = mb_strtolower($parte->modelo->prenda->nombre);

                if (($stock[$parte->id] ?? 0) >= 1) {
                    $this->inventario->registrar($parte, TipoMovimientoInventario::ARMADO, -1, $fecha, $user, nota: 'Se usó para armar');
                    $resultado['usadas'][] = $nombre;
                } else {
                    $resultado['confeccionadas'][] = $nombre;
                }
            }

            $nota = $resultado['confeccionadas'] ? 'Pieza nueva: '.implode(', ', $resultado['confeccionadas']).' (el tono puede variar)' : null;
            $this->inventario->registrar($entero, TipoMovimientoInventario::ARMADO, 1, $fecha, $user, nota: $nota);
        });

        return $resultado;
    }

    /**
     * Piezas sin su par: por cada producto con partes, las partes que tienen
     * piezas sueltas en alguna talla. Respeta la línea del usuario.
     *
     * @return Collection<int, array{entero_sku_id: int, producto: string, parte: string, talla: string, orden: int, sueltas: float}>
     */
    public function sinSuPar(?int $colegioId = null): Collection
    {
        $partes = ModeloParte::query()
            ->whereHas('modelo', fn ($q) => $q->when($colegioId, fn ($q) => $q->where('colegio_id', $colegioId)))
            // BUG-07: las piezas pueden ser de la otra línea (son parte del exterior de
            // esta línea): se cargan sin el filtro, como en Conjuntos.
            ->with([
                'modelo.prenda',
                'modelo.skus',
                'parte' => fn ($q) => $q->withoutGlobalScopes()->with([
                    'prenda',
                    'skus' => fn ($s) => $s->withoutGlobalScopes()->with('talla'),
                ]),
            ])
            ->get();

        $stock = $this->inventario->stockPorSku($partes->flatMap(fn (ModeloParte $p) => $p->parte->skus->pluck('id')));

        return $partes
            ->flatMap(fn (ModeloParte $p) => $p->parte->skus
                ->filter(fn (Sku $sku) => ($stock[$sku->id] ?? 0) > 0)
                ->map(fn (Sku $sku) => [
                    'entero_sku_id' => $p->modelo->skus->firstWhere('talla_id', $sku->talla_id)?->id,
                    'producto' => $p->modelo->prenda->nombre,
                    'parte' => $p->parte->prenda->nombre,
                    'talla' => $sku->talla->codigo,
                    'orden' => $sku->talla->orden,
                    'sueltas' => $stock[$sku->id],
                ]))
            ->filter(fn ($fila) => $fila['entero_sku_id'] !== null)
            ->sortBy(fn ($fila) => [$fila['producto'], $fila['orden'], $fila['parte']])
            ->values();
    }

    /**
     * Las partes del producto en la talla del producto (las que existen).
     *
     * @return Collection<int, Sku>
     */
    private function tallasDePartes(Sku $entero): Collection
    {
        $entero->loadMissing(['modelo.partes.parte.prenda', 'talla']);

        $skus = Sku::query()
            ->withoutGlobalScopes()
            ->with('modelo.prenda')
            ->whereIn('modelo_id', $entero->modelo->partes->pluck('parte_modelo_id'))
            ->where('talla_id', $entero->talla_id)
            ->get();

        $sinTalla = $entero->modelo->partes->reject(fn (ModeloParte $p) => $skus->contains('modelo_id', $p->parte_modelo_id));

        if ($sinTalla->isNotEmpty()) {
            $nombres = $sinTalla->map(fn (ModeloParte $p) => mb_strtolower($p->parte->prenda->nombre))->join(' y ');

            throw new InvalidArgumentException("Falta crear la talla {$entero->talla->codigo} de {$nombres}.");
        }

        return $skus;
    }
}
