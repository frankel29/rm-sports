<?php

/*
 * Archivo: tests/Unit/Domain/Ventas/VentasTest.php
 *
 * Tests del dominio de ventas: caja, venta de pieza y conjunto, reparto de
 * descuentos y aumentos entre líneas, anulación, cierre de caja, cambios de
 * talla, demanda no atendida, precios de conjunto por talla y cotización.
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Models\MovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Ventas\Enums\EstadoVenta;
use App\Domain\Ventas\Enums\TipoLineaVenta;
use App\Domain\Ventas\Models\Caja;
use App\Domain\Ventas\Models\Venta;
use App\Domain\Ventas\Services\CajaService;
use App\Domain\Ventas\Services\CambioTallaService;
use App\Domain\Ventas\Services\DemandaService;
use App\Domain\Ventas\Services\VentaService;
use App\Enums\RolUsuario;
use App\Models\User;
use App\Support\Centavos;
use Illuminate\Support\Carbon;

/**
 * Interior del colegio en tallas 36 y 38: camiseta de RM + medias de GL.
 * Talla 36: camiseta $11,50 + medias $1,50 = $13. Talla 38: $12,50 + $1,50.
 * El conjunto "interior" es de RM.
 */
beforeEach(function () {
    $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'Línea deportiva', 'activo' => true]);
    $this->gl = Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'Línea no deportiva', 'activo' => true]);
    $this->user = User::factory()->create();

    $colegio = Colegio::query()->create(['codigo' => 'COL', 'nombre' => 'Colegio de prueba']);
    $t36 = Talla::query()->create(['codigo' => '36', 'orden' => 36, 'tipo' => 'NUMERICA']);
    $t38 = Talla::query()->create(['codigo' => '38', 'orden' => 38, 'tipo' => 'NUMERICA']);
    $this->t36 = $t36;
    $this->t38 = $t38;

    $crearModelo = function (string $codigo, Responsable $responsable, array $precios) use ($colegio, $t36, $t38) {
        $prenda = Prenda::query()->create(['codigo' => $codigo, 'nombre' => $codigo, 'categoria' => 'ESCOLAR']);
        $modelo = Modelo::query()->create([
            'codigo' => $codigo,
            'colegio_id' => $colegio->id,
            'prenda_id' => $prenda->id,
            'tipo_abastecimiento' => 'FABRICADO',
            'responsable_id' => $responsable->id,
        ]);

        foreach ([$t36, $t38] as $talla) {
            $sku = Sku::query()->create(['modelo_id' => $modelo->id, 'talla_id' => $talla->id, 'codigo' => "{$codigo}-{$talla->codigo}"]);
            app(PrecioVentaService::class)->registrar($sku, $precios[$talla->codigo], true, Carbon::parse('2026-01-01'), $responsable);
            app(InventarioService::class)->registrar($sku, TipoMovimientoInventario::INVENTARIO_INICIAL, 10, Carbon::parse('2026-01-01'), $this->user);
        }

        return $modelo;
    };

    $this->camiseta = $crearModelo('CAMISETA', $this->rm, ['36' => 11.50, '38' => 12.50]);
    $this->medias = $crearModelo('MEDIAS', $this->gl, ['36' => 1.50, '38' => 1.50]);

    $this->interior = Kit::query()->create(['codigo' => 'INTERIOR', 'nombre' => 'Interior', 'responsable_id' => $this->rm->id]);
    $this->interior->componentes()->create(['modelo_id' => $this->camiseta->id, 'cantidad' => 1]);
    $this->interior->componentes()->create(['modelo_id' => $this->medias->id, 'cantidad' => 1]);

    $this->sku = fn (Modelo $modelo, Talla $talla) => Sku::query()->where('modelo_id', $modelo->id)->where('talla_id', $talla->id)->first();

    $this->cajas = app(CajaService::class);
    $this->ventas = app(VentaService::class);
    $this->inventario = app(InventarioService::class);
});

function abrirCajaDePrueba($test, array $montos = []): Caja
{
    return $test->cajas->abrir($test->user, $montos);
}

it('no permite vender sin caja abierta del día', function () {
    expect(fn () => $this->ventas->confirmar([['sku_id' => ($this->sku)($this->camiseta, $this->t36)->id]], $this->user))
        ->toThrow(InvalidArgumentException::class, 'No hay caja abierta');
});

it('vende una pieza suelta: total, línea de negocio y salida de inventario', function () {
    abrirCajaDePrueba($this);
    $sku = ($this->sku)($this->camiseta, $this->t38);

    $venta = $this->ventas->confirmar([['sku_id' => $sku->id, 'cantidad' => 2, 'descuento' => '1.00']], $this->user);

    expect($venta->total_lista)->toBe('25.00')
        ->and($venta->total_descuento)->toBe('1.00')
        ->and($venta->total)->toBe('24.00')
        ->and($venta->lineas->first()->responsable_id)->toBe($this->rm->id)
        ->and($this->inventario->stock($sku))->toBe(8.0);
});

it('un conjunto cuesta la suma de sus piezas y saca cada pieza en la misma talla', function () {
    abrirCajaDePrueba($this);

    $venta = $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $this->t36->id]], $this->user);

    expect($venta->total)->toBe('13.00')
        ->and($venta->lineas->where('tipo', TipoLineaVenta::COMPONENTE))->toHaveCount(2)
        ->and($this->inventario->stock(($this->sku)($this->camiseta, $this->t36)))->toBe(9.0)
        ->and($this->inventario->stock(($this->sku)($this->medias, $this->t36)))->toBe(9.0)
        ->and($this->inventario->stock(($this->sku)($this->camiseta, $this->t38)))->toBe(10.0);
});

it('el descuento del conjunto lo absorbe la línea dueña y GL recibe su parte completa', function () {
    abrirCajaDePrueba($this);

    $venta = $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $this->t36->id, 'descuento' => '1.00']], $this->user);

    expect($venta->total)->toBe('12.00')
        ->and($this->ventas->totalesPorResponsable($venta))->toBe([
            $this->rm->id => '10.50',
            $this->gl->id => '1.50',
        ]);
});

it('si el descuento supera la parte de la línea dueña, el resto pasa a la otra línea', function () {
    abrirCajaDePrueba($this);

    $venta = $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $this->t36->id, 'descuento' => '12.00']], $this->user);

    expect($venta->total)->toBe('1.00')
        ->and($this->ventas->totalesPorResponsable($venta))->toBe([
            $this->rm->id => '0.00',
            $this->gl->id => '1.00',
        ]);

    expect(fn () => $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $this->t36->id, 'descuento' => '13.01']], $this->user))
        ->toThrow(InvalidArgumentException::class);
});

it('si una pieza no tiene precio no se guarda nada de la venta', function () {
    abrirCajaDePrueba($this);
    $sinPrecio = Sku::query()->create(['modelo_id' => $this->camiseta->id, 'talla_id' => Talla::query()->create(['codigo' => '40', 'orden' => 40, 'tipo' => 'NUMERICA'])->id, 'codigo' => 'CAMISETA-40']);
    $conPrecio = ($this->sku)($this->camiseta, $this->t36);

    expect(fn () => $this->ventas->confirmar([['sku_id' => $conPrecio->id], ['sku_id' => $sinPrecio->id]], $this->user))
        ->toThrow(InvalidArgumentException::class, 'no tiene precio');

    expect(Venta::query()->count())->toBe(0)
        ->and($this->inventario->stock($conPrecio))->toBe(10.0);
});

it('un admin de RM vende piezas de GL y el movimiento queda en GL', function () {
    abrirCajaDePrueba($this);
    $adminRm = User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => $this->rm->id]);
    $this->actingAs($adminRm);

    $medias = Sku::query()->withoutGlobalScopes()->where('modelo_id', $this->medias->id)->where('talla_id', $this->t36->id)->first();
    $venta = $this->ventas->confirmar([['sku_id' => $medias->id]], $adminRm);

    $movimiento = MovimientoInventario::query()->withoutGlobalScopes()->where('referencia_id', $venta->id)->first();

    expect($venta->lineas->first()->responsable_id)->toBe($this->gl->id)
        ->and($movimiento->responsable_id)->toBe($this->gl->id);
});

it('anular devuelve las piezas al inventario y la venta deja de contar en la caja', function () {
    $caja = abrirCajaDePrueba($this);
    $venta = $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $this->t36->id]], $this->user);

    $this->ventas->anular($venta, $this->user, 'Cliente se arrepintió');

    expect($venta->fresh()->estado)->toBe(EstadoVenta::ANULADA)
        ->and($this->inventario->stock(($this->sku)($this->camiseta, $this->t36)))->toBe(10.0)
        ->and($this->inventario->stock(($this->sku)($this->medias, $this->t36)))->toBe(10.0)
        ->and($this->cajas->resumen($caja)->sum(fn ($fila) => (float) $fila['vendido']))->toBe(0.0);

    expect(fn () => $this->ventas->anular($venta->fresh(), $this->user, 'otra vez'))->toThrow(InvalidArgumentException::class);
});

it('no se anula una venta cuya caja ya se cerró', function () {
    $caja = abrirCajaDePrueba($this);
    $venta = $this->ventas->confirmar([['sku_id' => ($this->sku)($this->camiseta, $this->t36)->id]], $this->user);
    $this->cajas->cerrar($caja, [$this->rm->id => '11.50', $this->gl->id => 0], $this->user);

    expect(fn () => $this->ventas->anular($venta->fresh(), $this->user, 'tarde'))
        ->toThrow(InvalidArgumentException::class, 'ya se cerró');
});

it('el cierre muestra cuánto debe haber en cada caja y la diferencia con lo contado', function () {
    $caja = abrirCajaDePrueba($this, [$this->rm->id => '20.00', $this->gl->id => '5.00']);

    $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $this->t36->id, 'descuento' => '1.00']], $this->user);
    app(CambioTallaService::class)->registrar(($this->sku)($this->camiseta, $this->t36), ($this->sku)($this->camiseta, $this->t38), $this->user);

    $cerrada = $this->cajas->cerrar($caja, [$this->rm->id => '31.00', $this->gl->id => '6.50'], $this->user);

    $rm = $cerrada->lineas->firstWhere('responsable_id', $this->rm->id);
    $gl = $cerrada->lineas->firstWhere('responsable_id', $this->gl->id);

    // RM: 20 inicial + 10,50 del interior + 1,00 del cambio = 31,50; contaron 31 → falta 0,50.
    expect($rm->vendido)->toBe('11.50')
        ->and($rm->esperado)->toBe('31.50')
        ->and($rm->diferencia)->toBe('-0.50')
        ->and($gl->esperado)->toBe('6.50')
        ->and($gl->diferencia)->toBe('0.00')
        ->and(fn () => $this->cajas->cerrar($cerrada, [], $this->user))->toThrow(InvalidArgumentException::class);
});

it('solo hay una caja abierta a la vez y una por día', function () {
    abrirCajaDePrueba($this);

    expect(fn () => abrirCajaDePrueba($this))->toThrow(InvalidArgumentException::class, 'sigue abierta');
});

it('el cambio a una talla más cara cobra la diferencia y a una más barata no devuelve nada', function () {
    abrirCajaDePrueba($this);
    $c36 = ($this->sku)($this->camiseta, $this->t36);
    $c38 = ($this->sku)($this->camiseta, $this->t38);
    $cambios = app(CambioTallaService::class);

    $subida = $cambios->registrar($c36, $c38, $this->user);
    $bajada = $cambios->registrar($c38, $c36, $this->user);

    expect($subida->diferencia_cobrada)->toBe('1.00')
        ->and($bajada->diferencia_cobrada)->toBe('0.00')
        ->and($this->inventario->stock($c36))->toBe(10.0)
        ->and($this->inventario->stock($c38))->toBe(10.0)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::CAMBIO_TALLA)->count())->toBe(4);

    expect(fn () => $cambios->registrar($c36, ($this->sku)($this->medias, $this->t36), $this->user))
        ->toThrow(InvalidArgumentException::class, 'misma prenda');
});

it('registra demanda no atendida con o sin SKU existente', function () {
    $demandas = app(DemandaService::class);
    $t42 = Talla::query()->create(['codigo' => '42', 'orden' => 42, 'tipo' => 'NUMERICA']);

    $conSku = $demandas->registrar($this->medias, $this->t38->id, $this->user, 3);
    $sinSku = $demandas->registrar($this->camiseta, $t42->id, $this->user);

    expect($conSku->sku_id)->toBe(($this->sku)($this->medias, $this->t38)->id)
        ->and($conSku->responsable_id)->toBe($this->gl->id)
        ->and((float) $conSku->cantidad)->toBe(3.0)
        ->and($sinSku->sku_id)->toBeNull()
        ->and($sinSku->responsable_id)->toBe($this->rm->id);
});

describe('precio propio del conjunto', function () {
    beforeEach(function () {
        $this->precios = app(PrecioVentaService::class);
        $desde = Carbon::parse('2026-01-01');

        // Interior a $13,50 en 36 y $14 en 38; las medias de GL valen $1,20 dentro del conjunto.
        $this->precios->registrar($this->interior, 13.50, true, $desde, $this->rm, talla: $this->t36);
        $this->precios->registrar($this->interior, 14.00, true, $desde, $this->rm, talla: $this->t38);
        $this->mediasEnInterior = $this->interior->componentes()->where('modelo_id', $this->medias->id)->first();
        $this->precios->registrar($this->mediasEnInterior, 1.20, true, $desde, $this->rm);
    });

    it('cobra el precio del conjunto: GL recibe su precio dentro del conjunto y RM el resto', function () {
        abrirCajaDePrueba($this);

        $venta = $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $this->t36->id]], $this->user);

        expect($venta->total)->toBe('13.50')
            ->and($this->ventas->totalesPorResponsable($venta))->toBe([
                $this->rm->id => '12.30',
                $this->gl->id => '1.20',
            ]);
    });

    it('con descuento GL sigue recibiendo su parte fija', function () {
        abrirCajaDePrueba($this);

        $venta = $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $this->t36->id, 'cantidad' => 2, 'descuento' => '1.00']], $this->user);

        expect($venta->total)->toBe('26.00')
            ->and($this->ventas->totalesPorResponsable($venta))->toBe([
                $this->rm->id => '23.60',
                $this->gl->id => '2.40',
            ]);
    });

    it('la talla del conjunto es la de la línea dueña, aunque la pieza de la otra línea vaya en otra talla', function () {
        abrirCajaDePrueba($this);

        $venta = $this->ventas->confirmar([[
            'kit_id' => $this->interior->id,
            'talla_id' => $this->t38->id,
            'tallas' => [$this->medias->id => $this->t36->id],
        ]], $this->user);

        expect($venta->total)->toBe('14.00')
            ->and($this->inventario->stock(($this->sku)($this->medias, $this->t36)))->toBe(9.0);
    });

    it('sin precio en esa talla usa el precio general del conjunto, y sin ninguno la suma de las piezas', function () {
        abrirCajaDePrueba($this);
        $t40 = Talla::query()->create(['codigo' => '40', 'orden' => 40, 'tipo' => 'NUMERICA']);
        foreach ([$this->camiseta, $this->medias] as $modelo) {
            $sku = Sku::query()->create(['modelo_id' => $modelo->id, 'talla_id' => $t40->id, 'codigo' => "{$modelo->codigo}-40"]);
            $this->precios->registrar($sku, $modelo->is($this->camiseta) ? 13.00 : 1.50, true, Carbon::parse('2026-01-01'), $this->rm);
        }

        // Sin precio para la 40 ni general: suma de los precios sueltos (13 + 1,50).
        $sinPrecio = $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $t40->id]], $this->user);
        expect($sinPrecio->total)->toBe('14.50');

        $this->precios->registrar($this->interior, 13.90, true, Carbon::parse('2026-02-01'), $this->rm);
        $general = $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $t40->id]], $this->user);
        expect($general->total)->toBe('13.90');
    });

    it('un conjunto de una sola línea reparte su precio entre sus piezas según su precio suelto', function () {
        abrirCajaDePrueba($this);
        $exterior = Kit::query()->create(['codigo' => 'EXT', 'nombre' => 'Exterior', 'responsable_id' => $this->rm->id]);
        $exterior->componentes()->create(['modelo_id' => $this->camiseta->id, 'cantidad' => 2]);
        $this->precios->registrar($exterior, 20.00, true, Carbon::parse('2026-01-01'), $this->rm, talla: $this->t36);

        $venta = $this->ventas->confirmar([['kit_id' => $exterior->id, 'talla_id' => $this->t36->id]], $this->user);
        $componente = $venta->lineas->firstWhere('tipo', TipoLineaVenta::COMPONENTE);

        expect($venta->total)->toBe('20.00')
            ->and($componente->subtotal)->toBe('20.00')
            ->and($componente->precio_unitario)->toBe('10.00')
            ->and($this->inventario->stock(($this->sku)($this->camiseta, $this->t36)))->toBe(8.0);
    });

    it('rechaza la venta si el precio del conjunto no alcanza para la parte de la otra línea', function () {
        abrirCajaDePrueba($this);
        $this->precios->registrar($this->interior, 1.00, true, Carbon::parse('2026-03-01'), $this->rm, talla: $this->t36);

        expect(fn () => $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $this->t36->id]], $this->user))
            ->toThrow(InvalidArgumentException::class, 'menor que lo que cobran');
    });

    it('el precio por talla de un conjunto no cierra la vigencia de las otras tallas', function () {
        $this->precios->registrar($this->interior, 13.75, true, Carbon::parse('2026-06-01'), $this->rm, talla: $this->t36);

        expect($this->precios->vigente($this->interior, Carbon::parse('2026-07-01'), $this->t36)->precio)->toBe('13.75')
            ->and($this->precios->vigente($this->interior, Carbon::parse('2026-07-01'), $this->t38)->precio)->toBe('14.00')
            ->and(fn () => $this->precios->registrar(($this->sku)($this->camiseta, $this->t36), 1, true, Carbon::parse('2026-08-01'), $this->rm, talla: $this->t36))
            ->toThrow(InvalidArgumentException::class, 'Solo los conjuntos');
    });
});

it('repartir nunca da a una parte más que su peso y no pierde centavos', function () {
    expect(Centavos::repartir(2999, [1000, 1000, 1000]))->toBe([1000, 1000, 999])
        ->and(array_sum(Centavos::repartir(100, [1, 1, 1])))->toBe(100)
        ->and(Centavos::repartir(5, [0, 0]))->toBe([3, 2]);
});

it('el vendedor puede subir el precio de una pieza suelta', function () {
    abrirCajaDePrueba($this);

    $venta = $this->ventas->confirmar([['sku_id' => ($this->sku)($this->camiseta, $this->t36)->id, 'descuento' => '-0.50']], $this->user);

    expect($venta->total)->toBe('12.00')
        ->and($venta->total_descuento)->toBe('-0.50');
});

it('al subir el precio de un conjunto mixto el aumento es de la línea dueña y GL cobra igual su parte', function () {
    abrirCajaDePrueba($this);

    $venta = $this->ventas->confirmar([['kit_id' => $this->interior->id, 'talla_id' => $this->t36->id, 'descuento' => '-1.00']], $this->user);

    expect($venta->total)->toBe('14.00')
        ->and($this->ventas->totalesPorResponsable($venta))->toBe([
            $this->rm->id => '12.50',
            $this->gl->id => '1.50',
        ]);
});

describe('pantalla de venta', function () {
    it('cotiza igual que la venta registrada, sin tocar el inventario', function () {
        abrirCajaDePrueba($this);
        $items = [
            ['kit_id' => $this->interior->id, 'talla_id' => $this->t36->id, 'descuento' => '1.00'],
            ['sku_id' => ($this->sku)($this->camiseta, $this->t38)->id, 'descuento' => '-0.50'],
        ];

        $cotizacion = $this->ventas->cotizar($items);

        expect($cotizacion['total'])->toBe('25.00')
            ->and($cotizacion['items'][0]['total'])->toBe('12.00')
            ->and($cotizacion['items'][1]['total'])->toBe('13.00')
            ->and($cotizacion['por_responsable'])->toBe([$this->rm->id => '23.50', $this->gl->id => '1.50'])
            ->and($this->inventario->stock(($this->sku)($this->camiseta, $this->t36)))->toBe(10.0);

        $venta = $this->ventas->confirmar($items, $this->user);

        expect($venta->total)->toBe($cotizacion['total'])
            ->and($this->ventas->totalesPorResponsable($venta))->toEqual($cotizacion['por_responsable']);
    });

    it('la caja se abre sola con la primera venta del día', function () {
        $caja = $this->cajas->asegurarDeHoy($this->user);

        expect($caja->estaAbierta())->toBeTrue()
            ->and($caja->fecha->isToday())->toBeTrue()
            ->and($this->cajas->asegurarDeHoy($this->user)->id)->toBe($caja->id);
    });

    it('cierra sola la caja que quedó abierta de otro día, sin diferencias', function () {
        $ayer = $this->cajas->abrir($this->user, [$this->rm->id => '5.00'], Carbon::yesterday());
        Venta::query()->create([
            'caja_id' => $ayer->id, 'fecha_hecho' => Carbon::yesterday(), 'user_id' => $this->user->id,
            'canal' => 'LOCAL', 'estado' => EstadoVenta::CONFIRMADA, 'total_lista' => 0, 'total_descuento' => 0, 'total' => 0,
        ]);

        $hoy = $this->cajas->asegurarDeHoy($this->user);
        $ayer->refresh();

        expect($hoy->id)->not->toBe($ayer->id)
            ->and($ayer->estaAbierta())->toBeFalse()
            ->and($ayer->lineas->firstWhere('responsable_id', $this->rm->id)->diferencia)->toBe('0.00');
    });
});
