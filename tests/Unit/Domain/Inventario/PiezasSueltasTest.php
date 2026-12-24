<?php

/*
 * Archivo: tests/Unit/Domain/Inventario/PiezasSueltasTest.php
 *
 * Tests de PiezasSueltasService: desarmar al vender una parte, anular, vender
 * la suelta, validar piezas, contar sin par y armar.
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Inventario\Services\PiezasSueltasService;
use App\Domain\Ventas\Services\CajaService;
use App\Domain\Ventas\Services\VentaService;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Exterior 34 ($18, su propio precio) = chompa ($10 suelta) + pantalón ($8
 * suelto). Hay 3 exteriores y ninguna pieza suelta.
 */
beforeEach(function () {
    $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM', 'activo' => true]);
    $this->user = User::factory()->create();
    $colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    $this->t34 = Talla::query()->create(['codigo' => '34', 'orden' => 34, 'tipo' => 'NUMERICA']);

    $crear = function (string $nombre, float $precio) use ($colegio) {
        $prenda = Prenda::query()->create(['nombre' => $nombre, 'categoria' => 'DEPORTIVO']);
        $modelo = Modelo::query()->create(['colegio_id' => $colegio->id, 'prenda_id' => $prenda->id, 'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $this->rm->id]);
        $sku = Sku::query()->create(['modelo_id' => $modelo->id, 'talla_id' => $this->t34->id]);
        app(PrecioVentaService::class)->registrar($sku, $precio, true, Carbon::parse('2026-01-01'), $this->rm);

        return $sku;
    };

    $this->exterior = $crear('Exterior', 18);
    $this->chompa = $crear('Chompa', 10);
    $this->pantalon = $crear('Pantalón', 8);
    $this->exterior->modelo->partes()->createMany([
        ['parte_modelo_id' => $this->chompa->modelo_id],
        ['parte_modelo_id' => $this->pantalon->modelo_id],
    ]);

    $this->inventario = app(InventarioService::class);
    $this->inventario->registrar($this->exterior, TipoMovimientoInventario::INVENTARIO_INICIAL, 3, Carbon::parse('2026-01-01'), $this->user);
    $this->ventas = app(VentaService::class);
    $this->piezas = app(PiezasSueltasService::class);
    app(CajaService::class)->asegurarDeHoy($this->user);
});

it('vender solo la chompa: sale un exterior, se cobra la chompa y queda un pantalón suelto', function () {
    $venta = $this->ventas->confirmar([['sku_id' => $this->chompa->id, 'desarmar_sku_id' => $this->exterior->id]], $this->user);

    expect($venta->total)->toBe('10.00')
        ->and($this->inventario->stock($this->exterior))->toBe(2.0)
        ->and($this->inventario->stock($this->chompa))->toBe(0.0)
        ->and($this->inventario->stock($this->pantalon))->toBe(1.0);
});

it('anular esa venta vuelve a dejar el exterior completo', function () {
    $venta = $this->ventas->confirmar([['sku_id' => $this->chompa->id, 'desarmar_sku_id' => $this->exterior->id]], $this->user);

    $this->ventas->anular($venta, $this->user, 'Error');

    expect($this->inventario->stock($this->exterior))->toBe(3.0)
        ->and($this->inventario->stock($this->pantalon))->toBe(0.0);
});

it('el pantalón suelto se vende después como cualquier producto', function () {
    $this->ventas->confirmar([['sku_id' => $this->chompa->id, 'desarmar_sku_id' => $this->exterior->id]], $this->user);
    $venta = $this->ventas->confirmar([['sku_id' => $this->pantalon->id]], $this->user);

    expect($venta->total)->toBe('8.00')
        ->and($this->inventario->stock($this->pantalon))->toBe(0.0)
        ->and($this->piezas->sinSuPar())->toBeEmpty();
});

it('no deja desarmar con una pieza que no es parte de ese producto', function () {
    expect(fn () => $this->ventas->confirmar([['sku_id' => $this->chompa->id, 'desarmar_sku_id' => $this->chompa->id]], $this->user))
        ->toThrow(InvalidArgumentException::class, 'no es parte');
});

it('cuenta las piezas sin su par', function () {
    $this->ventas->confirmar([['sku_id' => $this->chompa->id, 'desarmar_sku_id' => $this->exterior->id, 'cantidad' => 2]], $this->user);

    expect($this->piezas->sinSuPar()->all())->toBe([[
        'entero_sku_id' => $this->exterior->id, 'producto' => 'Exterior', 'parte' => 'Pantalón',
        'talla' => '34', 'orden' => 34, 'sueltas' => 2.0,
    ]]);
});

it('armar usa el pantalón suelto y confecciona la chompa que falta', function () {
    $this->ventas->confirmar([['sku_id' => $this->chompa->id, 'desarmar_sku_id' => $this->exterior->id]], $this->user);

    $resultado = $this->piezas->armar($this->exterior, $this->user);

    expect($resultado)->toBe(['usadas' => ['pantalón'], 'confeccionadas' => ['chompa']])
        ->and($this->inventario->stock($this->exterior))->toBe(3.0)
        ->and($this->inventario->stock($this->pantalon))->toBe(0.0);
});

it('avisa si a una parte le falta esa talla', function () {
    Sku::query()->whereKey($this->pantalon->id)->delete();

    expect(fn () => $this->piezas->armar($this->exterior, $this->user))
        ->toThrow(InvalidArgumentException::class, 'Falta crear la talla 34 de pantalón');
});
