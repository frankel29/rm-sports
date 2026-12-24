<?php

/*
 * Archivo: app/Domain/Ventas/Services/CambioTallaService.php
 *
 * Servicio de cambios de talla.
 * Qué hace: solo entre tallas del mismo producto; cobra la diferencia si la
 * talla nueva es más cara y nunca devuelve dinero; registra el cambio y los
 * dos movimientos (entra la devuelta, sale la entregada). Exige caja abierta.
 * Lo usa: la pestaña "Cambio de talla" de la pantalla de venta.
 */

namespace App\Domain\Ventas\Services;

use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Ventas\Models\CambioTalla;
use App\Models\User;
use App\Support\AlcanceResponsable;
use App\Support\Centavos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * No hay devoluciones, solo cambios de talla de la misma prenda. Si la talla
 * nueva es más cara se cobra la diferencia; si es más barata no se devuelve
 * nada. Lo cobrado entra en la caja de la línea dueña de la prenda.
 */
class CambioTallaService
{
    public function __construct(
        private readonly CajaService $cajaService,
        private readonly PrecioVentaService $precioVentaService,
        private readonly InventarioService $inventarioService,
    ) {}

    /**
     * $diferenciaCobrada permite al vendedor ajustar (o perdonar) la
     * diferencia; por defecto se cobra la diferencia de precios.
     */
    public function registrar(
        Sku $devuelto,
        Sku $entregado,
        User $user,
        int $cantidad = 1,
        string|float|null $diferenciaCobrada = null,
        ?string $nota = null,
    ): CambioTalla {
        if ($devuelto->modelo_id !== $entregado->modelo_id) {
            throw new InvalidArgumentException('Solo se puede cambiar por otra talla de la misma prenda.');
        }

        if ($devuelto->is($entregado)) {
            throw new InvalidArgumentException('Elige una talla distinta a la devuelta.');
        }

        if ($cantidad < 1) {
            throw new InvalidArgumentException('La cantidad debe ser mayor que cero.');
        }

        $caja = $this->cajaService->exigirAbiertaDeHoy();

        return AlcanceResponsable::ignorar(fn () => DB::transaction(function () use ($devuelto, $entregado, $user, $cantidad, $diferenciaCobrada, $nota, $caja) {
            $precioDevuelto = $this->precioDe($devuelto);
            $precioEntregado = $this->precioDe($entregado);

            $cobrado = $diferenciaCobrada === null
                ? max(0, ($precioEntregado - $precioDevuelto) * $cantidad)
                : Centavos::desde($diferenciaCobrada);

            if ($cobrado < 0) {
                throw new InvalidArgumentException('En un cambio no se devuelve dinero.');
            }

            $cambio = CambioTalla::query()->create([
                'caja_id' => $caja->id,
                'fecha_hecho' => Carbon::today(),
                'user_id' => $user->id,
                'sku_devuelto_id' => $devuelto->id,
                'sku_entregado_id' => $entregado->id,
                'responsable_id' => $devuelto->modelo->responsable_id,
                'cantidad' => $cantidad,
                'precio_devuelto' => Centavos::aDecimal($precioDevuelto),
                'precio_entregado' => Centavos::aDecimal($precioEntregado),
                'diferencia_cobrada' => Centavos::aDecimal($cobrado),
                'nota' => $nota,
            ]);

            $this->inventarioService->registrar($devuelto, TipoMovimientoInventario::CAMBIO_TALLA, $cantidad, $cambio->fecha_hecho, $user, $cambio);
            $this->inventarioService->registrar($entregado, TipoMovimientoInventario::CAMBIO_TALLA, -1 * $cantidad, $cambio->fecha_hecho, $user, $cambio);

            return $cambio;
        }));
    }

    private function precioDe(Sku $sku): int
    {
        $sku->loadMissing(['modelo.prenda', 'talla']);

        return $this->precioVentaService->centavos($sku)
            ?? throw new InvalidArgumentException("{$sku->modelo->prenda->nombre} talla {$sku->talla->codigo} no tiene precio.");
    }
}
