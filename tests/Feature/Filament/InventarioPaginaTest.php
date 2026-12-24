<?php

/*
 * Archivo: tests/Feature/Filament/InventarioPaginaTest.php
 *
 * Tests de la pantalla Inventario: carga, vendedor sin acceso, contar, rechazo
 * de letras, llegó mercadería, visibilidad por línea y negativos en rojo.
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Models\MovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Enums\RolUsuario;
use App\Filament\Pages\Inventario;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'Línea deportiva', 'activo' => true]);
    $this->gl = Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'Línea no deportiva', 'activo' => true]);
    $this->colegio = Colegio::query()->create(['codigo' => 'HM', 'nombre' => 'Hermano Miguel']);
    $this->t34 = Talla::query()->create(['codigo' => '34', 'orden' => 34, 'tipo' => 'NUMERICA']);
    $this->t36 = Talla::query()->create(['codigo' => '36', 'orden' => 36, 'tipo' => 'NUMERICA']);

    $crear = function (string $nombre, Responsable $linea, string $abastecimiento) {
        $prenda = Prenda::query()->create(['codigo' => mb_strtoupper($nombre), 'nombre' => $nombre, 'categoria' => 'ESCOLAR']);
        $modelo = Modelo::query()->create([
            'codigo' => 'HM-'.mb_strtoupper($nombre), 'colegio_id' => $this->colegio->id, 'prenda_id' => $prenda->id,
            'tipo_abastecimiento' => $abastecimiento, 'responsable_id' => $linea->id,
        ]);
        foreach ([$this->t34, $this->t36] as $talla) {
            Sku::query()->create(['modelo_id' => $modelo->id, 'talla_id' => $talla->id, 'codigo' => "{$modelo->codigo}-{$talla->codigo}"]);
        }

        return $modelo;
    };

    $this->exterior = $crear('Exterior', $this->rm, 'FABRICADO');
    $this->camisa = $crear('Camisa', $this->gl, 'COMPRADO');
    $this->admin = User::factory()->conRol(RolUsuario::ADMIN)->create();
    $this->sku = fn (Modelo $modelo, Talla $talla) => Sku::query()->withoutGlobalScopes()->where('modelo_id', $modelo->id)->where('talla_id', $talla->id)->first();
    $this->stock = fn (Modelo $modelo, Talla $talla) => app(InventarioService::class)->stock(($this->sku)($modelo, $talla));
});

it('carga la página de inventario', function () {
    $this->actingAs($this->admin)->get('/admin/inventario')->assertSuccessful();
});

it('el vendedor no ve el inventario del panel', function () {
    $this->actingAs(User::factory()->conRol(RolUsuario::VENDEDOR)->create())->get('/admin/inventario')->assertRedirect('/vender');
});

it('cuenta por colegio, producto y talla: solo guarda las tallas escritas', function () {
    $this->actingAs($this->admin);
    $s34 = ($this->sku)($this->exterior, $this->t34);
    app(InventarioService::class)->registrar($s34, TipoMovimientoInventario::INVENTARIO_INICIAL, 8, now(), $this->admin);

    Livewire::test(Inventario::class)
        ->call('irA', 'contar')
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', $this->exterior->id)
        ->set("cantidades.{$s34->id}", '5')
        ->call('guardar')
        ->assertNotified('Conteo guardado: 1 talla(s) corregidas.')
        ->assertSet('cantidades', []);

    expect(($this->stock)($this->exterior, $this->t34))->toBe(5.0)
        ->and(MovimientoInventario::query()->where('sku_id', ($this->sku)($this->exterior, $this->t36)->id)->exists())->toBeFalse();
});

it('rechaza conteos con letras sin guardar nada', function () {
    $this->actingAs($this->admin);
    $s34 = ($this->sku)($this->exterior, $this->t34);

    Livewire::test(Inventario::class)
        ->call('irA', 'contar')
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', $this->exterior->id)
        ->set("cantidades.{$s34->id}", 'cinco')
        ->call('guardar')
        ->assertNotified('Escribe solo números enteros (0, 1, 2…).');

    expect(MovimientoInventario::query()->count())->toBe(0);
});

it('lo que llegó se suma: confección para lo fabricado, compra para lo comprado', function () {
    $this->actingAs($this->admin);

    Livewire::test(Inventario::class)
        ->call('irA', 'llego')
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', $this->exterior->id)
        ->assertSee('¿Cuántos se terminaron de confeccionar?')
        ->set('cantidades.'.($this->sku)($this->exterior, $this->t36)->id, '12')
        ->call('guardar')
        ->tap(fn ($pagina) => expect(collect($pagina->instance()->producto['tallas'])->firstWhere('talla', '36')['quedan'])->toBe(12.0))
        ->call('elegirProducto', $this->camisa->id)
        ->assertSee('¿Cuántos llegaron del proveedor?')
        ->set('cantidades.'.($this->sku)($this->camisa, $this->t34)->id, '4')
        ->call('guardar');

    expect(($this->stock)($this->exterior, $this->t36))->toBe(12.0)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::PRODUCCION)->count())->toBe(1)
        ->and(($this->stock)($this->camisa, $this->t34))->toBe(4.0)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::COMPRA)->count())->toBe(1);
});

it('cada administrador de línea ve solo sus productos', function () {
    $adminGl = User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => $this->gl->id]);
    $this->actingAs($adminGl);

    Livewire::test(Inventario::class)
        ->call('elegirColegio', $this->colegio->id)
        ->assertSee('Camisa')
        ->assertDontSee('Exterior');
});

it('muestra en rojo lo vendido sin stock registrado', function () {
    $this->actingAs($this->admin);
    app(InventarioService::class)->registrar(($this->sku)($this->exterior, $this->t34), TipoMovimientoInventario::VENTA, -2, now(), $this->admin);

    Livewire::test(Inventario::class)
        ->call('elegirColegio', $this->colegio->id)
        ->assertSee('se vendió más de lo que el sistema tenía registrado');
});
