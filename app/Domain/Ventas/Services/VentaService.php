<?php

/*
 * Archivo: app/Domain/Ventas/Services/VentaService.php
 *
 * Servicio central de ventas del POS (no factura; eso es del SRI).
 * Qué hace:
 *  - confirmar(): exige caja abierta, arma cada ítem (pieza suelta, conjunto o
 *    parte de un exterior), guarda cabecera y líneas y saca el inventario.
 *  - cotizar(): el mismo cálculo sin guardar (la pantalla lo muestra antes de
 *    cobrar).
 *  - anular(): solo con la caja del día abierta; reversa los movimientos.
 *  - Reglas de precio: el precio de la hoja lo pone el sistema; el vendedor
 *    solo da el precio que cobra (descuento o aumento). En un conjunto, las
 *    piezas de la otra línea cobran su precio fijo y la línea dueña absorbe
 *    descuentos y aumentos (regla 3).
 */

namespace App\Domain\Ventas\Services;

use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\KitComponente;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Models\MovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Inventario\Services\PiezasSueltasService;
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
 * Un conjunto tiene precio propio por talla (si no lo tiene, cuesta la suma
 * de sus piezas). Las piezas de la otra línea cobran su precio dentro del
 * conjunto y la línea dueña se queda con el resto; el descuento lo absorbe
 * la línea dueña (ej. interior de RM a $13,50: GL siempre recibe su $1,50).
 */
class VentaService
{
    public function __construct(
        private readonly CajaService $cajaService,
        private readonly PrecioVentaService $precioVentaService,
        private readonly InventarioService $inventarioService,
        private readonly PiezasSueltasService $piezasSueltas,
    ) {}

    /**
     * Cada ítem es una pieza suelta o un conjunto:
     *   ['sku_id' => 10, 'cantidad' => 1, 'descuento' => '0.50']
     *   ['kit_id' => 3, 'talla_id' => 7, 'cantidad' => 1, 'descuento' => '1.00']
     * Un conjunto lleva todas sus piezas en la misma talla; 'tallas'
     * (modelo_id => talla_id) permite la excepción de mezclar tallas.
     * El vendedor puede subir el precio de un producto: un descuento negativo
     * es un aumento ('descuento' => '-0.50' cobra 50 centavos más).
     * En vez del descuento se puede dar el precio que se cobra por unidad
     * ('precio' => '12.50'): el descuento sale del precio de la hoja vigente,
     * nunca de lo que diga quien llama.
     * Vender solo una parte de un producto que se guarda junto (la chompa de
     * un exterior): ['sku_id' => chompa 34, 'desarmar_sku_id' => exterior 34].
     * Sale el exterior, se cobra la chompa y el pantalón queda suelto.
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
                $armado = $this->armar($item);
                $this->persistir($venta, $armado, $user);

                $lista += $armado['subtotal'];
                $descuento += $armado['descuento'];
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
            // REV-01: si dos personas anulan a la vez, la segunda espera aquí y
            // luego ve la venta ya anulada (además, la base no deja reversar dos veces).
            $venta = Venta::query()->whereKey($venta->getKey())->lockForUpdate()->firstOrFail();

            if ($venta->estaAnulada()) {
                throw new InvalidArgumentException('La venta ya está anulada.');
            }

            $venta->movimientos()
                ->whereIn('tipo', [TipoMovimientoInventario::VENTA, TipoMovimientoInventario::DESARME])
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

    /**
     * Lo que costaría la venta sin registrar nada: total, descuento y cuánto
     * va a cada línea. La pantalla de venta lo muestra antes de cobrar y usa
     * el mismo cálculo que confirmar().
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{lista: string, descuento: string, total: string, items: array<int, array{subtotal: string, total: string}>, por_responsable: array<int, string>}
     */
    public function cotizar(array $items): array
    {
        return AlcanceResponsable::ignorar(function () use ($items) {
            $lista = 0;
            $descuento = 0;
            $porItem = [];
            $porResponsable = [];

            foreach ($items as $i => $item) {
                $armado = $this->armar($item);

                $lista += $armado['subtotal'];
                $descuento += $armado['descuento'];
                $porItem[$i] = [
                    'subtotal' => Centavos::aDecimal($armado['subtotal']),
                    'total' => Centavos::aDecimal($armado['subtotal'] - $armado['descuento']),
                ];

                foreach ($armado['piezas'] as $pieza) {
                    $responsable = (int) $pieza['sku']->modelo->responsable_id;
                    $porResponsable[$responsable] = ($porResponsable[$responsable] ?? 0) + $pieza['subtotal'] - $pieza['descuento'];
                }
            }

            ksort($porResponsable);

            return [
                'lista' => Centavos::aDecimal($lista),
                'descuento' => Centavos::aDecimal($descuento),
                'total' => Centavos::aDecimal($lista - $descuento),
                'items' => $porItem,
                'por_responsable' => array_map(fn (int $monto) => Centavos::aDecimal($monto), $porResponsable),
            ];
        });
    }

    /**
     * Calcula un ítem (pieza suelta o conjunto) sin escribir nada: subtotal,
     * descuento y lo que vale cada pieza.
     *
     * @param  array<string, mixed>  $item
     * @return array{kit: ?Kit, desarmar?: ?Sku, cantidad: int, subtotal: int, descuento: int, piezas: array<int, array{sku: Sku, cantidad: float, subtotal: int, descuento: int}>}
     */
    private function armar(array $item): array
    {
        $cantidad = $this->cantidadValida($item['cantidad'] ?? 1);

        if (! isset($item['kit_id'])) {
            $sku = $this->skuVendible($item['sku_id'] ?? null);
            $subtotal = $this->precioDe($sku) * $cantidad;
            $descuento = $this->descuentoDe($item, $subtotal, $cantidad);

            if ($descuento > $subtotal) {
                throw new InvalidArgumentException("El descuento de {$this->nombre($sku)} es mayor que su precio.");
            }

            return [
                'kit' => null,
                'desarmar' => isset($item['desarmar_sku_id']) ? $this->piezasSueltas->enteroDe($sku, (int) $item['desarmar_sku_id']) : null,
                'cantidad' => $cantidad,
                'subtotal' => $subtotal,
                'descuento' => $descuento,
                'piezas' => [['sku' => $sku, 'cantidad' => (float) $cantidad, 'subtotal' => $subtotal, 'descuento' => $descuento]],
            ];
        }

        $kit = Kit::query()->find($item['kit_id'])
            ?? throw new InvalidArgumentException('Un conjunto de la lista ya no existe: quítalo de la lista.');

        if (! $kit->activo) {
            throw new InvalidArgumentException("El conjunto {$kit->nombre} ya no se vende (lo desactivaron): quítalo de la lista.");
        }
        $componentes = $kit->componentes()->get();

        if ($componentes->isEmpty()) {
            throw new InvalidArgumentException("El conjunto {$kit->nombre} no tiene productos definidos.");
        }

        $tallas = $item['tallas'] ?? [];

        // Resolver SKU y precio suelto de cada pieza antes de escribir nada.
        $piezas = $componentes->map(function (KitComponente $componente) use ($item, $tallas, $cantidad, $kit) {
            $tallaId = $tallas[$componente->modelo_id] ?? $item['talla_id'] ?? null;

            $sku = Sku::query()->with(['modelo', 'talla'])
                ->where('modelo_id', $componente->modelo_id)
                ->where('talla_id', $tallaId)
                ->first()
                ?? throw new InvalidArgumentException("El conjunto {$kit->nombre} no tiene esa talla en todos sus productos.");
            $this->exigirQueSeVenda($sku);

            $cantidadPiezas = $cantidad * (float) $componente->cantidad;

            return [
                'componente' => $componente,
                'sku' => $sku,
                'cantidad' => $cantidadPiezas,
                'lista' => (int) round($this->precioDe($sku) * $cantidadPiezas),
            ];
        })->values()->all();

        foreach ($this->subtotalesConjunto($kit, $piezas, $cantidad) as $i => $subtotalPieza) {
            $piezas[$i]['subtotal'] = $subtotalPieza;
        }

        $subtotal = array_sum(array_column($piezas, 'subtotal'));
        $descuento = $this->descuentoDe($item, $subtotal, $cantidad);

        if ($descuento > $subtotal) {
            throw new InvalidArgumentException("El descuento del conjunto {$kit->nombre} es mayor que su precio.");
        }

        foreach ($this->repartirDescuentoConjunto($descuento, $piezas, $kit->responsable_id) as $i => $descuentoPieza) {
            $piezas[$i]['descuento'] = $descuentoPieza;
        }

        return [
            'kit' => $kit,
            'cantidad' => $cantidad,
            'subtotal' => $subtotal,
            'descuento' => $descuento,
            'piezas' => $piezas,
        ];
    }

    /**
     * Guarda el ítem armado: la cabecera del conjunto (si lo es), una línea
     * por pieza y su salida del inventario.
     *
     * @param  array{kit: ?Kit, desarmar?: ?Sku, cantidad: int, subtotal: int, descuento: int, piezas: array<int, array{sku: Sku, cantidad: float, subtotal: int, descuento: int}>}  $armado
     */
    private function persistir(Venta $venta, array $armado, User $user): void
    {
        $cabecera = null;

        if ($armado['desarmar'] ?? null) {
            $this->piezasSueltas->desarmar($armado['desarmar'], (float) $armado['cantidad'], $user, $venta->fecha_hecho, $venta);
        }

        if ($armado['kit']) {
            $cabecera = $venta->lineas()->create([
                'tipo' => TipoLineaVenta::CONJUNTO,
                'kit_id' => $armado['kit']->id,
                'responsable_id' => $armado['kit']->responsable_id,
                'cantidad' => $armado['cantidad'],
                'precio_unitario' => Centavos::aDecimal(intdiv($armado['subtotal'], $armado['cantidad'])),
                'subtotal' => Centavos::aDecimal($armado['subtotal']),
                'descuento' => Centavos::aDecimal($armado['descuento']),
                'total' => Centavos::aDecimal($armado['subtotal'] - $armado['descuento']),
            ]);
        }

        foreach ($armado['piezas'] as $pieza) {
            $venta->lineas()->create([
                'parent_id' => $cabecera?->id,
                'tipo' => $cabecera ? TipoLineaVenta::COMPONENTE : TipoLineaVenta::PIEZA,
                'sku_id' => $pieza['sku']->id,
                'kit_id' => $cabecera?->kit_id,
                'responsable_id' => $pieza['sku']->modelo->responsable_id,
                'cantidad' => $pieza['cantidad'],
                'precio_unitario' => Centavos::aDecimal((int) round($pieza['subtotal'] / $pieza['cantidad'])),
                'subtotal' => Centavos::aDecimal($pieza['subtotal']),
                'descuento' => Centavos::aDecimal($pieza['descuento']),
                'total' => Centavos::aDecimal($pieza['subtotal'] - $pieza['descuento']),
            ]);

            $this->inventarioService->registrar(
                sku: $pieza['sku'],
                tipo: TipoMovimientoInventario::VENTA,
                cantidad: -1 * $pieza['cantidad'],
                fechaHecho: $venta->fecha_hecho,
                user: $user,
                referencia: $venta,
            );
        }
    }

    /**
     * Cuánto vale cada pieza dentro del conjunto. Con precio de conjunto, las
     * piezas de la otra línea cobran su precio dentro del conjunto (o su
     * precio suelto si no tienen) y las de la línea dueña se reparten el resto
     * en proporción a su precio suelto. Sin precio de conjunto, cada pieza
     * vale su precio suelto.
     *
     * La talla del conjunto es la mayor entre las piezas de la línea dueña
     * (en el interior manda la camiseta, no la talla de las medias).
     *
     * @param  array<int, array{componente: KitComponente, sku: Sku, cantidad: float, lista: int}>  $piezas
     * @return array<int, int>
     */
    private function subtotalesConjunto(Kit $kit, array $piezas, int $cantidad): array
    {
        $propias = $this->piezasDeLinea($piezas, $kit->responsable_id);
        // Si la línea dueña no tiene piezas en el conjunto, todas se reparten el precio.
        $grupoResto = $propias ?: $piezas;
        $fijas = array_diff_key($piezas, $grupoResto);

        $tallaConjunto = collect($grupoResto)->map(fn ($p) => $p['sku']->talla)->sortByDesc('orden')->first();
        $precioConjunto = $this->precioVentaService->centavos($kit, $tallaConjunto);

        if ($precioConjunto === null) {
            return array_column($piezas, 'lista');
        }

        $total = $precioConjunto * $cantidad;

        $subtotales = [];
        foreach ($fijas as $i => $pieza) {
            $precioEnConjunto = $this->precioVentaService->centavos($pieza['componente']);
            $subtotales[$i] = $precioEnConjunto !== null
                ? (int) round($precioEnConjunto * $pieza['cantidad'])
                : $pieza['lista'];
        }

        $resto = $total - array_sum($subtotales);

        if ($resto < 0) {
            throw new InvalidArgumentException("El precio del conjunto {$kit->nombre} en talla {$tallaConjunto->codigo} es menor que lo que cobran las piezas de la otra línea.");
        }

        $subtotales += Centavos::repartir($resto, array_map(fn ($p) => $p['lista'], $grupoResto));
        ksort($subtotales);

        return $subtotales;
    }

    /**
     * @param  array<int, array<string, mixed>>  $piezas
     * @return array<int, array<string, mixed>>
     */
    private function piezasDeLinea(array $piezas, int $responsableId): array
    {
        return array_filter($piezas, fn ($p) => (int) $p['sku']->modelo->responsable_id === $responsableId);
    }

    /**
     * Primero absorben el descuento las piezas de la línea dueña del conjunto
     * (en proporción a lo que valen en el conjunto); solo si las supera, el
     * resto pasa a las piezas de la otra línea. Un aumento (descuento
     * negativo) es todo de la línea dueña: la otra sigue cobrando su parte.
     *
     * @param  array<int, array{sku: Sku, cantidad: float, subtotal: int}>  $piezas
     * @return array<int, int>
     */
    private function repartirDescuentoConjunto(int $descuento, array $piezas, int $responsableDueno): array
    {
        $resultado = array_fill_keys(array_keys($piezas), 0);

        $propias = $this->piezasDeLinea($piezas, $responsableDueno);
        $ajenas = array_diff_key($piezas, $propias);

        if ($descuento < 0) {
            $grupo = $propias ?: $piezas;
            $aumentos = Centavos::repartir(-$descuento, array_map(fn ($p) => $p['subtotal'], $grupo));

            foreach ($aumentos as $i => $aumento) {
                $resultado[$i] = -$aumento;
            }

            return $resultado;
        }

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
        return $this->precioVentaService->centavos($sku)
            ?? throw new InvalidArgumentException("{$this->nombre($sku)} no tiene precio.");
    }

    /**
     * Cómo lo nombra la familia: "Camiseta talla 36", nunca el código.
     */
    /**
     * La talla que se quiere vender (REV-05): si la borraron, aviso en vez de
     * "No encontrado".
     */
    private function skuVendible(mixed $skuId): Sku
    {
        $sku = Sku::query()->with('modelo')->find($skuId)
            ?? throw new InvalidArgumentException('Un producto de la lista ya no existe (lo borraron): quítalo de la lista.');

        $this->exigirQueSeVenda($sku);

        return $sku;
    }

    /**
     * REV-29 (decisión 2026-12-23): un producto o talla desactivado no se
     * cobra aunque ya estuviera en la lista; se avisa para que no pase
     * desapercibido.
     */
    private function exigirQueSeVenda(Sku $sku): void
    {
        if (! $sku->activo || ! $sku->modelo?->activo) {
            throw new InvalidArgumentException("{$this->nombre($sku)} ya no se vende (lo desactivaron): quítalo de la lista.");
        }
    }

    private function nombre(Sku $sku): string
    {
        $sku->loadMissing(['modelo.prenda', 'talla']);

        return "{$sku->modelo->prenda->nombre} talla {$sku->talla->codigo}";
    }

    /**
     * El descuento del ítem en centavos: el que viene, o la diferencia entre
     * la hoja y el precio que se cobra (negativa si se cobra más).
     *
     * @param  array<string, mixed>  $item
     */
    private function descuentoDe(array $item, int $subtotal, int $cantidad): int
    {
        if (! array_key_exists('precio', $item)) {
            return Centavos::desde($item['descuento'] ?? 0);
        }

        if (! is_numeric($item['precio']) || (float) $item['precio'] < 0) {
            throw new InvalidArgumentException('El precio debe ser un número, cero o más.');
        }

        return $subtotal - Centavos::desde($item['precio']) * $cantidad;
    }

    private function cantidadValida(mixed $cantidad): int
    {
        if (! is_numeric($cantidad) || (int) $cantidad != $cantidad || (int) $cantidad < 1) {
            throw new InvalidArgumentException('La cantidad debe ser un número entero mayor que cero.');
        }

        return (int) $cantidad;
    }
}
