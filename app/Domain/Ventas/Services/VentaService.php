<?php

namespace App\Domain\Ventas\Services;

use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Models\MovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Ventas\Enums\Canal;
use App\Domain\Ventas\Enums\EstadoVenta;
use App\Domain\Ventas\Enums\TipoLineaVenta;
use App\Domain\Ventas\Models\Venta;
use App\Domain\Ventas\Models\VentaLinea;
use App\Models\User;
use App\Support\AlcanceResponsable;
use App\Support\Centavos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Registra ventas del POS. No factura (eso lo hace el sistema del SRI): arma
 * la lista, calcula el total, separa cuánto es de RM y cuánto de GL y saca
 * las piezas del inventario.
 *
 * Un conjunto cuesta la suma de sus piezas en la talla elegida. Su descuento
 * lo absorbe la línea dueña del conjunto; la otra línea cobra su parte
 * completa (ej. interior de RM: GL siempre recibe su $1,50).
 */
class VentaService
{
    public function __construct(
        private readonly CajaService $cajaService,
        private readonly PrecioVentaService $precioVentaService,
        private readonly InventarioService $inventarioService,
    ) {}

    /**
     * Cada ítem es una pieza suelta o un conjunto:
     *   ['sku_id' => 10, 'cantidad' => 1, 'descuento' => '0.50']
     *   ['kit_id' => 3, 'talla_id' => 7, 'cantidad' => 1, 'descuento' => '1.00']
     * Un conjunto lleva todas sus piezas en la misma talla; 'tallas'
     * (modelo_id => talla_id) permite la excepción de mezclar tallas.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function confirmar(array $items, User $user, Canal $canal = Canal::LOCAL, ?string $nota = null): Venta
    {
        if ($items === []) {
            throw new InvalidArgumentException('La venta no tiene productos.');
        }

        $caja = $this->cajaService->exigirAbiertaDeHoy();
        $fecha = Carbon::today();

        return AlcanceResponsable::ignorar(fn () => DB::transaction(function () use ($items, $user, $canal, $nota, $caja, $fecha) {
            $venta = Venta::query()->create([
                'caja_id' => $caja->id,
                'fecha_hecho' => $fecha,
                'user_id' => $user->id,
                'canal' => $canal,
                'estado' => EstadoVenta::CONFIRMADA,
                'total_lista' => 0,
                'total_descuento' => 0,
                'total' => 0,
                'nota' => $nota,
            ]);

            $lista = 0;
            $descuento = 0;

            foreach ($items as $item) {
                $cantidad = $this->cantidadValida($item['cantidad'] ?? 1);
                $descuentoItem = Centavos::desde($item['descuento'] ?? 0);

                if ($descuentoItem < 0) {
                    throw new InvalidArgumentException('El descuento no puede ser negativo.');
                }

                $linea = isset($item['kit_id'])
                    ? $this->agregarConjunto($venta, Kit::query()->findOrFail($item['kit_id']), $item, $cantidad, $descuentoItem, $user)
                    : $this->agregarPieza($venta, Sku::query()->with('modelo')->findOrFail($item['sku_id'] ?? null), $cantidad, $descuentoItem, $user);

                $lista += Centavos::desde($linea->subtotal);
                $descuento += $descuentoItem;
            }

            $venta->update([
                'total_lista' => Centavos::aDecimal($lista),
                'total_descuento' => Centavos::aDecimal($descuento),
                'total' => Centavos::aDecimal($lista - $descuento),
            ]);

            return $venta->load('lineas');
        }));
    }

    /**
     * Solo mientras la caja del día sigue abierta: después ya se contó el
     * dinero. Las piezas vuelven al inventario con movimientos de reverso.
     */
    public function anular(Venta $venta, User $user, string $motivo): Venta
    {
        if ($venta->estaAnulada()) {
            throw new InvalidArgumentException('La venta ya está anulada.');
        }

        if (! $venta->caja->estaAbierta()) {
            throw new InvalidArgumentException('La caja de esta venta ya se cerró: no se puede anular.');
        }

        if (trim($motivo) === '') {
            throw new InvalidArgumentException('Indica el motivo de la anulación.');
        }

        return AlcanceResponsable::ignorar(fn () => DB::transaction(function () use ($venta, $user, $motivo) {
            $venta->movimientos()
                ->where('tipo', TipoMovimientoInventario::VENTA)
                ->get()
                ->each(fn (MovimientoInventario $movimiento) => $this->inventarioService->reversar($movimiento, $user, "Anulación de venta #{$venta->id}"));

            $venta->update([
                'estado' => EstadoVenta::ANULADA,
                'anulada_por' => $user->id,
                'anulada_en' => now(),
                'motivo_anulacion' => $motivo,
            ]);

            return $venta;
        }));
    }

    /**
     * Total por línea de negocio de una venta (responsable_id => monto).
     *
     * @return array<int, string>
     */
    public function totalesPorResponsable(Venta $venta): array
    {
        return $venta->lineas()
            ->whereIn('tipo', [TipoLineaVenta::PIEZA, TipoLineaVenta::COMPONENTE])
            ->get()
            ->groupBy('responsable_id')
            ->map(fn ($lineas) => Centavos::aDecimal($lineas->sum(fn (VentaLinea $l) => Centavos::desde($l->total))))
            ->all();
    }

    private function agregarPieza(Venta $venta, Sku $sku, int $cantidad, int $descuento, User $user, ?VentaLinea $conjunto = null, ?float $cantidadPiezas = null): VentaLinea
    {
        $precio = $this->precioDe($sku);
        $piezas = $cantidadPiezas ?? (float) $cantidad;
        $subtotal = (int) round($precio * $piezas);

        if ($descuento > $subtotal) {
            throw new InvalidArgumentException("El descuento de {$sku->codigo} es mayor que su precio.");
        }

        $linea = $venta->lineas()->create([
            'parent_id' => $conjunto?->id,
            'tipo' => $conjunto ? TipoLineaVenta::COMPONENTE : TipoLineaVenta::PIEZA,
            'sku_id' => $sku->id,
            'kit_id' => $conjunto?->kit_id,
            'responsable_id' => $sku->modelo->responsable_id,
            'cantidad' => $piezas,
            'precio_unitario' => Centavos::aDecimal($precio),
            'subtotal' => Centavos::aDecimal($subtotal),
            'descuento' => Centavos::aDecimal($descuento),
            'total' => Centavos::aDecimal($subtotal - $descuento),
        ]);

        $this->inventarioService->registrar(
            sku: $sku,
            tipo: TipoMovimientoInventario::VENTA,
            cantidad: -1 * $piezas,
            fechaHecho: $venta->fecha_hecho,
            user: $user,
            referencia: $venta,
        );

        return $linea;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function agregarConjunto(Venta $venta, Kit $kit, array $item, int $cantidad, int $descuento, User $user): VentaLinea
    {
        $componentes = $kit->componentes()->get();

        if ($componentes->isEmpty()) {
            throw new InvalidArgumentException("El conjunto {$kit->codigo} no tiene piezas definidas.");
        }

        $tallas = $item['tallas'] ?? [];

        // Resolver SKU, precio y subtotal de cada pieza antes de escribir nada.
        $piezas = $componentes->map(function ($componente) use ($item, $tallas, $cantidad, $kit) {
            $tallaId = $tallas[$componente->modelo_id] ?? $item['talla_id'] ?? null;

            $sku = Sku::query()->with('modelo')
                ->where('modelo_id', $componente->modelo_id)
                ->where('talla_id', $tallaId)
                ->first()
                ?? throw new InvalidArgumentException("El conjunto {$kit->codigo} no tiene esa talla en todas sus piezas.");

            $cantidadPiezas = $cantidad * (float) $componente->cantidad;

            return [
                'sku' => $sku,
                'cantidad' => $cantidadPiezas,
                'subtotal' => (int) round($this->precioDe($sku) * $cantidadPiezas),
            ];
        })->values();

        $subtotal = $piezas->sum('subtotal');

        if ($descuento > $subtotal) {
            throw new InvalidArgumentException("El descuento del conjunto {$kit->codigo} es mayor que su precio.");
        }

        $cabecera = $venta->lineas()->create([
            'tipo' => TipoLineaVenta::CONJUNTO,
            'kit_id' => $kit->id,
            'responsable_id' => $kit->responsable_id,
            'cantidad' => $cantidad,
            'precio_unitario' => Centavos::aDecimal(intdiv($subtotal, $cantidad)),
            'subtotal' => Centavos::aDecimal($subtotal),
            'descuento' => Centavos::aDecimal($descuento),
            'total' => Centavos::aDecimal($subtotal - $descuento),
        ]);

        $descuentos = $this->repartirDescuentoConjunto($descuento, $piezas->all(), $kit->responsable_id);

        foreach ($piezas as $i => $pieza) {
            $this->agregarPieza($venta, $pieza['sku'], $cantidad, $descuentos[$i], $user, $cabecera, $pieza['cantidad']);
        }

        return $cabecera;
    }

    /**
     * Primero absorben el descuento las piezas de la línea dueña del conjunto
     * (en proporción a su precio); solo si las supera, el resto pasa a las
     * piezas de la otra línea.
     *
     * @param  array<int, array{sku: Sku, cantidad: float, subtotal: int}>  $piezas
     * @return array<int, int>
     */
    private function repartirDescuentoConjunto(int $descuento, array $piezas, ?int $responsableDueno): array
    {
        $resultado = array_fill_keys(array_keys($piezas), 0);

        $propias = array_filter($piezas, fn ($p) => $p['sku']->modelo->responsable_id === $responsableDueno);
        $ajenas = array_diff_key($piezas, $propias);

        foreach ([$propias, $ajenas] as $grupo) {
            if ($descuento === 0 || $grupo === []) {
                continue;
            }

            $pesos = array_map(fn ($p) => $p['subtotal'], $grupo);
            $aplicado = min($descuento, array_sum($pesos));

            foreach (Centavos::repartir($aplicado, $pesos) as $i => $parte) {
                $resultado[$i] = $parte;
            }

            $descuento -= $aplicado;
        }

        return $resultado;
    }

    private function precioDe(Sku $sku): int
    {
        $precio = $this->precioVentaService->vigente($sku)
            ?? throw new InvalidArgumentException("{$sku->codigo} no tiene precio de venta vigente.");

        return Centavos::desde($this->precioVentaService->calcularConIva($precio));
    }

    private function cantidadValida(mixed $cantidad): int
    {
        if (! is_numeric($cantidad) || (int) $cantidad != $cantidad || (int) $cantidad < 1) {
            throw new InvalidArgumentException('La cantidad debe ser un número entero mayor que cero.');
        }

        return (int) $cantidad;
    }
}
