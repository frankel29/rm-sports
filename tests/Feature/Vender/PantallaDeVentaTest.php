<?php

/*
 * Archivo: tests/Feature/Vender/PantallaDeVentaTest.php
 *
 * Tests de la pantalla de venta: acceso por rol, exterior + interior con
 * reparto, medias del interior, sumar, rebajar/subir precio, vender sin stock,
 * "No había", ventas de hoy con anulación, cambio de talla y admin de una
 * línea vendiendo la otra.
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
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Ventas\Enums\EstadoVenta;
use App\Domain\Ventas\Models\DemandaNoAtendida;
use App\Domain\Ventas\Models\Venta;
use App\Enums\RolUsuario;
use App\Filament\Vender\Pages\Vender;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/**
 * Hermano Miguel como en la hoja de precios: exterior, camiseta,
 * pantaloneta (RM) y medias (GL, tallas 6-8 y 8-10); interior = camiseta +
 * pantaloneta + medias a $13,50 en talla 36, con $1,50 fijos para GL.
 */
beforeEach(function () {
    $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'Línea deportiva', 'activo' => true]);
    $this->gl = Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'Línea no deportiva', 'activo' => true]);
    $this->vendedor = User::factory()->conRol(RolUsuario::VENDEDOR)->create();

    $this->colegio = Colegio::query()->create(['codigo' => 'HM', 'nombre' => 'Hermano Miguel']);
    $desde = Carbon::parse('2026-01-01');
    $precios = app(PrecioVentaService::class);
    $inventario = app(InventarioService::class);

    $talla = fn (string $codigo, int $orden) => Talla::query()->create(['codigo' => $codigo, 'orden' => $orden, 'tipo' => 'NUMERICA']);
    $this->t34 = $talla('34', 34);
    $this->t36 = $talla('36', 36);
    $this->t68 = $talla('6-8', 6);
    $this->t810 = $talla('8-10', 8);

    $crear = function (string $nombre, Responsable $linea, array $preciosPorTalla) use ($desde, $precios, $inventario) {
        $prenda = Prenda::query()->create(['codigo' => mb_strtoupper($nombre), 'nombre' => $nombre, 'categoria' => 'ESCOLAR']);
        $modelo = Modelo::query()->create([
            'codigo' => 'HM-'.mb_strtoupper($nombre), 'colegio_id' => $this->colegio->id, 'prenda_id' => $prenda->id,
            'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $linea->id,
        ]);

        foreach ($preciosPorTalla as [$talla, $precio]) {
            $sku = Sku::query()->create(['modelo_id' => $modelo->id, 'talla_id' => $talla->id, 'codigo' => "{$modelo->codigo}-{$talla->codigo}"]);
            $precios->registrar($sku, $precio, true, $desde, $linea);
            $inventario->registrar($sku, TipoMovimientoInventario::INVENTARIO_INICIAL, 5, $desde, $this->vendedor);
        }

        return $modelo;
    };

    $this->exterior = $crear('Exterior', $this->rm, [[$this->t34, 18.00], [$this->t36, 19.00]]);
    $this->camiseta = $crear('Camiseta', $this->rm, [[$this->t34, 7.00], [$this->t36, 7.00]]);
    $this->pantaloneta = $crear('Pantaloneta', $this->rm, [[$this->t34, 6.00], [$this->t36, 6.00]]);
    $this->medias = $crear('Medias', $this->gl, [[$this->t68, 2.00], [$this->t810, 2.00]]);

    $this->interior = Kit::query()->create(['colegio_id' => $this->colegio->id, 'nombre' => 'Interior', 'responsable_id' => $this->rm->id]);
    foreach ([$this->camiseta, $this->pantaloneta, $this->medias] as $pieza) {
        $this->interior->componentes()->create(['modelo_id' => $pieza->id, 'cantidad' => 1]);
    }
    $precios->registrar($this->interior->componentes()->where('modelo_id', $this->medias->id)->first(), 1.50, true, $desde, $this->rm);
    $precios->registrar($this->interior, 13.50, true, $desde, $this->rm, talla: $this->t36);

    $this->sku = fn (Modelo $modelo, Talla $talla) => Sku::query()->where('modelo_id', $modelo->id)->where('talla_id', $talla->id)->first();
    $this->stock = fn (Modelo $modelo, Talla $talla) => app(InventarioService::class)->stock(($this->sku)($modelo, $talla));
});

it('el vendedor entra a la pantalla de venta pero no a la administración', function () {
    $this->actingAs($this->vendedor)->get('/vender')->assertSuccessful()->assertSee('Hermano Miguel');
    $this->actingAs($this->vendedor)->get('/admin/inventario')->assertRedirect('/vender');
});

it('la entrada del sistema manda al vendedor a vender y al administrador al panel', function () {
    $this->actingAs($this->vendedor)->get('/')->assertRedirect('/vender');
    $this->actingAs(User::factory()->conRol(RolUsuario::ADMIN)->create())->get('/')->assertRedirect('/admin');
});

it('el taller no entra a vender', function () {
    $this->actingAs(User::factory()->conRol(RolUsuario::TALLER)->create())->get('/vender')->assertForbidden();
});

it('vende un exterior y un interior: total, reparto RM/GL e inventario', function () {
    $this->actingAs($this->vendedor);

    Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$this->exterior->id)
        ->call('tocarTalla', $this->t34->id)
        ->call('elegirProducto', 'k'.$this->interior->id)
        ->call('elegirAparte', $this->medias->id, $this->t68->id)
        ->call('tocarTalla', $this->t36->id)
        ->assertSet('lista.0.precio', '18,00')
        ->assertSet('lista.1.precio', '13,50')
        ->assertSee('$31,50')
        ->assertSee('RM $30,00')
        ->assertSee('GL $1,50')
        ->call('cobrar')
        ->assertSet('lista', []);

    $venta = Venta::query()->sole();

    expect($venta->total)->toBe('31.50')
        ->and($venta->user_id)->toBe($this->vendedor->id)
        ->and(($this->stock)($this->exterior, $this->t34))->toBe(4.0)
        ->and(($this->stock)($this->camiseta, $this->t36))->toBe(4.0)
        ->and(($this->stock)($this->medias, $this->t68))->toBe(4.0)
        ->and(($this->stock)($this->medias, $this->t810))->toBe(5.0);
});

it('el interior pide primero la talla de las medias', function () {
    $this->actingAs($this->vendedor);

    Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'k'.$this->interior->id)
        ->call('tocarTalla', $this->t36->id)
        ->assertSet('lista', [])
        ->assertNotified('Elige primero la talla de medias.');
});

it('tocar dos veces la misma talla suma la cantidad', function () {
    $this->actingAs($this->vendedor);

    Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$this->camiseta->id)
        ->call('tocarTalla', $this->t34->id)
        ->call('tocarTalla', $this->t34->id)
        ->assertCount('lista', 1)
        ->assertSet('lista.0.cantidad', 2)
        ->assertSee('$14,00');
});

it('el vendedor rebaja o sube el precio; en el interior GL sigue recibiendo su parte fija', function () {
    $this->actingAs($this->vendedor);

    Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'k'.$this->interior->id)
        ->call('elegirAparte', $this->medias->id, $this->t810->id)
        ->call('tocarTalla', $this->t36->id)
        ->set('lista.0.precio', '12,50')
        ->assertSet('lista.0.precio', '12,50')
        ->assertSee('RM $11,00')
        ->assertSee('GL $1,50')
        ->call('elegirProducto', 'm'.$this->exterior->id)
        ->call('tocarTalla', $this->t36->id)
        ->set('lista.1.precio', '20')
        ->assertSet('lista.1.precio', '20,00')
        ->call('cobrar');

    $venta = Venta::query()->sole();

    expect($venta->total)->toBe('32.50')
        ->and($venta->total_descuento)->toBe('0.00');
});

it('rechaza un precio escrito con letras y vuelve al de la hoja', function () {
    $this->actingAs($this->vendedor);

    Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$this->exterior->id)
        ->call('tocarTalla', $this->t34->id)
        ->set('lista.0.precio', 'doce')
        ->assertSet('lista.0.precio', '18,00');
});

it('vende aunque no quede stock (queda en negativo para avisar)', function () {
    $this->actingAs($this->vendedor);
    $componente = Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$this->exterior->id);

    foreach (range(1, 6) as $_) {
        $componente->call('tocarTalla', $this->t34->id);
    }

    $componente->call('cobrar');

    expect(($this->stock)($this->exterior, $this->t34))->toBe(-1.0);
});

it('anota con un toque lo que pidieron y no había', function () {
    $this->actingAs($this->vendedor);

    Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'k'.$this->interior->id)
        ->call('alternarNoHabia')
        ->call('tocarTalla', $this->t34->id)
        ->assertSet('noHabia', false)
        ->assertSet('lista', []);

    $demandas = DemandaNoAtendida::query()->get();

    expect($demandas)->toHaveCount(2)
        ->and($demandas->pluck('modelo_id')->sort()->values()->all())->toBe(collect([$this->camiseta->id, $this->pantaloneta->id])->sort()->values()->all())
        ->and($demandas->first()->talla_id)->toBe($this->t34->id);
});

it('muestra las ventas de hoy y permite anularlas con motivo', function () {
    $this->actingAs($this->vendedor);

    $pagina = Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$this->exterior->id)
        ->call('tocarTalla', $this->t34->id)
        ->call('cobrar')
        ->call('irA', 'hoy')
        ->assertSee('Exterior talla 34');

    $venta = Venta::query()->sole();

    $pagina->callAction('anular', ['motivo' => 'Se registró dos veces'], ['venta' => $venta->id])
        ->assertSee('Anulada');

    expect($venta->refresh()->estado)->toBe(EstadoVenta::ANULADA)
        ->and(($this->stock)($this->exterior, $this->t34))->toBe(5.0);
});

it('registra un cambio de talla y dice cuánto cobrar', function () {
    $this->actingAs($this->vendedor);

    Livewire::test(Vender::class)
        ->call('irA', 'cambio')
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProductoCambio', 'm'.$this->exterior->id)
        ->call('elegirDevuelve', ($this->sku)($this->exterior, $this->t34)->id)
        ->call('elegirLleva', ($this->sku)($this->exterior, $this->t36)->id)
        ->assertSee('cobra $1,00')
        ->call('registrarCambio')
        ->assertNotified();

    expect(($this->stock)($this->exterior, $this->t34))->toBe(6.0)
        ->and(($this->stock)($this->exterior, $this->t36))->toBe(4.0);
});

it('un administrador de una sola línea vende también productos de la otra', function () {
    $adminRm = User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => $this->rm->id]);
    $this->actingAs($adminRm);

    Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$this->medias->id)
        ->call('tocarTalla', $this->t68->id)
        ->call('cobrar');

    expect(Venta::query()->sole()->total)->toBe('2.00');
});
