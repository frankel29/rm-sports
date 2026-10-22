<?php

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
