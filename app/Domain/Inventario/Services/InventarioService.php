<?php

/*
 * Archivo: app/Domain/Inventario/Services/InventarioService.php
 *
 * Servicio del kardex de productos (toda la lógica de stock, regla 6).
 * Qué hace:
 *  - registrar(): crea un movimiento; un solo inventario inicial por talla y
 *    ubicación (el reversado no cuenta).
 *  - reversar(): movimiento opuesto, una sola vez, nunca de un reverso.
 *  - stock() / stockPorSku(): suma de movimientos (stock negativo permitido,
 *    regla 7); kardex() con saldo acumulado.
 *  - registrarConteo(): el primer conteo es inventario inicial; luego solo
 *    registra la diferencia como ajuste.
 *  - registrarIngreso(): lo que llegó entra como PRODUCCION o COMPRA.
 * Corregido BUG-02 (2026-12-22): el stock suma todos los movimientos de la
 * talla, sin importar la línea guardada en cada uno.
 */

namespace App\Domain\Inventario\Services;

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

class InventarioService
{
    public function registrar(
        Sku $sku,
        TipoMovimientoInventario $tipo,
        float $cantidad,
        CarbonInterface $fechaHecho,
        User $user,
        ?Model $referencia = null,
        ?float $costoUnitario = null,
        ?string $ubicacion = null,
        string $origen = 'CAPTURA',
        ?string $nota = null,
    ): MovimientoInventario {
        if ($tipo === TipoMovimientoInventario::INVENTARIO_INICIAL && $this->tieneInventarioInicial($sku, $ubicacion)) {
            $donde = $ubicacion ? " en {$ubicacion}" : '';
            $sku->loadMissing(['modelo' => fn ($q) => $q->withoutGlobalScopes()->with('prenda'), 'talla']);
            throw new InvalidArgumentException("{$sku->modelo?->prenda?->nombre} talla {$sku->talla?->codigo} ya tiene inventario inicial{$donde}; corrige con un ajuste.");
        }

        return MovimientoInventario::create([
            'sku_id' => $sku->id,
            'tipo' => $tipo,
            'cantidad' => $cantidad,
            'costo_unitario' => $costoUnitario,
            'fecha_hecho' => $fechaHecho,
            'referencia_type' => $referencia?->getMorphClass(),
            'referencia_id' => $referencia?->getKey(),
            'responsable_id' => $sku->modelo->responsable_id,
            'ubicacion' => $ubicacion,
            'origen' => $origen,
            'user_id' => $user->id,
            'nota' => $nota,
        ]);
    }

    public function reversar(MovimientoInventario $movimiento, User $user, ?string $nota = null): MovimientoInventario
    {
        if ($movimiento->tipo === TipoMovimientoInventario::REVERSO) {
            throw new InvalidArgumentException('No se puede reversar un movimiento que ya es un reverso.');
        }

        $yaReversado = MovimientoInventario::query()
            ->where('movimiento_reversado_id', $movimiento->id)
            ->exists();

        if ($yaReversado) {
            throw new InvalidArgumentException('Este movimiento ya fue reversado anteriormente.');
        }

        return MovimientoInventario::create([
            'sku_id' => $movimiento->sku_id,
            'tipo' => TipoMovimientoInventario::REVERSO,
            'cantidad' => -1 * (float) $movimiento->cantidad,
            'costo_unitario' => $movimiento->costo_unitario,
            'fecha_hecho' => now(),
            'referencia_type' => $movimiento->referencia_type,
            'referencia_id' => $movimiento->referencia_id,
            'responsable_id' => $movimiento->responsable_id,
            'ubicacion' => $movimiento->ubicacion,
            'origen' => $movimiento->origen,
            'user_id' => $user->id,
            'nota' => $nota,
            'movimiento_reversado_id' => $movimiento->id,
        ]);
    }

    public function stock(Sku $sku, ?CarbonInterface $fecha = null): float
    {
        return (float) MovimientoInventario::query()
            ->where('sku_id', $sku->id)
            ->when($fecha, fn ($query) => $query->whereDate('fecha_hecho', '<=', $fecha))
            ->sum('cantidad');
    }

    /**
     * Stock de varias tallas en una sola consulta (sku_id => cantidad). Las
     * tallas sin movimientos no aparecen: valen 0.
     *
     * @param  iterable<int, int>  $skuIds
     * @return array<int, float>
     */
    public function stockPorSku(iterable $skuIds): array
    {
        return MovimientoInventario::query()
            ->whereIn('sku_id', collect($skuIds)->all())
            ->groupBy('sku_id')
            ->selectRaw('sku_id, SUM(cantidad) AS total')
            ->pluck('total', 'sku_id')
            ->map(fn ($total) => (float) $total)
            ->all();
    }

    /**
     * Kardex ordenado cronológicamente con saldo acumulado.
     *
     * @return Collection<int, MovimientoInventario>
     */
    public function kardex(Sku $sku, ?CarbonInterface $desde = null, ?CarbonInterface $hasta = null): Collection
    {
        $movimientos = MovimientoInventario::query()
            ->where('sku_id', $sku->id)
            ->when($desde, fn ($query) => $query->whereDate('fecha_hecho', '>=', $desde))
            ->when($hasta, fn ($query) => $query->whereDate('fecha_hecho', '<=', $hasta))
            ->orderBy('fecha_hecho')
            ->orderBy('id')
            ->get();

        $saldo = $desde ? $this->stock($sku, $desde->copy()->subDay()) : 0.0;

        return $movimientos->map(function (MovimientoInventario $movimiento) use (&$saldo) {
            $saldo += (float) $movimiento->cantidad;
            $movimiento->setAttribute('saldo', $saldo);

            return $movimiento;
        });
    }

    /**
     * El dueño contó $contado unidades. La primera vez queda como inventario
     * inicial; después se registra solo la diferencia con lo que dice el
     * sistema, como ajuste. Si coincide no se registra nada.
     */
    public function registrarConteo(Sku $sku, float $contado, User $user, ?CarbonInterface $fecha = null): ?MovimientoInventario
    {
        if ($contado < 0 || floor($contado) != $contado) {
            throw new InvalidArgumentException('Lo contado debe ser un número entero, cero o más.');
        }

        $fecha ??= Carbon::today();

        return DB::transaction(function () use ($sku, $contado, $user, $fecha) {
            $this->bloquear($sku);

            if (! MovimientoInventario::query()->where('sku_id', $sku->id)->exists()) {
                return $contado > 0
                    ? $this->registrar($sku, TipoMovimientoInventario::INVENTARIO_INICIAL, $contado, $fecha, $user, nota: 'Conteo')
                    : null;
            }

            $diferencia = $contado - $this->stock($sku);

            return $diferencia != 0
                ? $this->registrar($sku, TipoMovimientoInventario::AJUSTE, $diferencia, $fecha, $user, nota: 'Conteo')
                : null;
        });
    }

    /**
     * "Conteo inicial" desde Productos (REV-02): deja el stock IGUAL a lo
     * contado. Si antes ya hubo movimientos (ventas antes de contar), el
     * inventario inicial es lo contado menos lo que ya se movió: se contaron
     * 10 después de vender 2 → el inicial fue 12. Si lo contado es menor que
     * lo que dice el sistema por entradas previas, la diferencia va como
     * ajuste. Un solo inventario inicial por talla y ubicación.
     */
    public function registrarConteoInicial(Sku $sku, float $contado, User $user, CarbonInterface $fecha, ?string $ubicacion = null, ?string $nota = null): MovimientoInventario
    {
        if ($contado < 0 || floor($contado) != $contado) {
            throw new InvalidArgumentException('Lo contado debe ser un número entero, cero o más.');
        }

        return DB::transaction(function () use ($sku, $contado, $user, $fecha, $ubicacion, $nota) {
            $this->bloquear($sku);

            $previo = $this->stock($sku);
            $diferencia = $contado - $previo;
            $tipo = $diferencia >= 0 ? TipoMovimientoInventario::INVENTARIO_INICIAL : TipoMovimientoInventario::AJUSTE;
            $detalle = $previo != 0 ? "Contado {$contado}; el sistema ya tenía {$previo}" : null;

            return $this->registrar($sku, $tipo, $diferencia, $fecha, $user,
                ubicacion: $ubicacion,
                nota: collect([$nota, $detalle])->filter()->join('. ') ?: null,
            );
        });
    }

    /**
     * Entra mercadería nueva: lo que se terminó de confeccionar (si el
     * producto se fabrica) o lo que llegó del proveedor (si se compra).
     */
    public function registrarIngreso(Sku $sku, float $cantidad, User $user, ?CarbonInterface $fecha = null): MovimientoInventario
    {
        if ($cantidad <= 0 || floor($cantidad) != $cantidad) {
            throw new InvalidArgumentException('La cantidad que llegó debe ser un número entero mayor que cero.');
        }

        $tipo = $sku->modelo->esFabricado() ? TipoMovimientoInventario::PRODUCCION : TipoMovimientoInventario::COMPRA;

        return $this->registrar($sku, $tipo, $cantidad, $fecha ?? Carbon::today(), $user);
    }

    /**
     * REV-24: si dos personas cuentan la misma talla a la vez, la segunda
     * espera a que la primera termine y calcula la diferencia con lo ya
     * corregido (si no, la corrección se aplicaría dos veces).
     */
    private function bloquear(Sku $sku): void
    {
        Sku::query()->withoutGlobalScopes()->whereKey($sku->getKey())->lockForUpdate()->first();
    }

    public function tieneStockNegativo(Sku $sku): bool
    {
        return $this->stock($sku) < 0;
    }

    /**
     * Un inventario inicial reversado no cuenta: permite volver a cargarlo bien.
     * Con $ubicacion solo mira esa ubicación: el mismo SKU se cuenta una vez
     * en LOCAL y otra en BODEGA.
     */
    public function tieneInventarioInicial(Sku $sku, ?string $ubicacion = null): bool
    {
        return MovimientoInventario::query()
            ->where('sku_id', $sku->id)
            ->where('tipo', TipoMovimientoInventario::INVENTARIO_INICIAL)
            ->when($ubicacion, fn ($query) => $query->where('ubicacion', $ubicacion))
            ->whereNotIn('id', MovimientoInventario::query()->whereNotNull('movimiento_reversado_id')->select('movimiento_reversado_id'))
            ->exists();
    }
}
