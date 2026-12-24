<?php

/*
 * Archivo: tests/Feature/Vender/VenderUnaParteTest.php
 *
 * Tests de vender una parte del exterior (chompa sola, desarme automático,
 * pantalón suelto) y de armar desde Inventario.
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\ModeloParte;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Ventas\Models\Venta;
use App\Enums\RolUsuario;
use App\Filament\Pages\Inventario;
use App\Filament\Resources\Modelos\Pages\EditModelo;
use App\Filament\Resources\Modelos\RelationManagers\PartesRelationManager;
use App\Filament\Vender\Pages\Vender;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/**
 * Exterior 34 a $18 (su propio precio), chompa suelta $10, pantalón suelto
 * $8. Hay 3 exteriores y ninguna pieza suelta.
 */
beforeEach(function () {
    $rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM', 'activo' => true]);
    $this->colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    $this->t34 = Talla::query()->create(['codigo' => '34', 'orden' => 34, 'tipo' => 'NUMERICA']);
    $this->admin = User::factory()->conRol(RolUsuario::ADMIN)->create();

    $crear = function (string $nombre, float $precio) use ($rm) {
        $prenda = Prenda::query()->create(['nombre' => $nombre, 'categoria' => 'DEPORTIVO']);
        $modelo = Modelo::query()->create(['colegio_id' => $this->colegio->id, 'prenda_id' => $prenda->id, 'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $rm->id]);
        $sku = Sku::query()->create(['modelo_id' => $modelo->id, 'talla_id' => $this->t34->id]);
        app(PrecioVentaService::class)->registrar($sku, $precio, true, Carbon::parse('2026-01-01'), $rm);

        return $sku;
    };

    $this->exterior = $crear('Exterior', 18);
    $this->chompa = $crear('Chompa', 10);
    $this->pantalon = $crear('Pantalón', 8);
    app(InventarioService::class)->registrar($this->exterior, TipoMovimientoInventario::INVENTARIO_INICIAL, 3, Carbon::parse('2026-01-01'), $this->admin);
    $this->stock = fn (Sku $sku) => app(InventarioService::class)->stock($sku);
});

function definirPartesDelExterior($test): void
{
    $test->exterior->modelo->partes()->createMany([
        ['parte_modelo_id' => $test->chompa->modelo_id],
        ['parte_modelo_id' => $test->pantalon->modelo_id],
    ]);
}

it('el administrador agrega las partes del exterior en su pestaña Partes', function () {
    $this->actingAs($this->admin);

    Livewire::test(PartesRelationManager::class, ['ownerRecord' => $this->exterior->modelo, 'pageClass' => EditModelo::class])
        ->callTableAction('create', data: ['parte_modelo_id' => $this->chompa->modelo_id])
        ->assertHasNoTableActionErrors()
        ->callTableAction('create', data: ['parte_modelo_id' => $this->chompa->modelo_id])
        ->assertHasTableActionErrors(['parte_modelo_id' => 'unique']);

    expect(ModeloParte::query()->sole()->parte_modelo_id)->toBe($this->chompa->modelo_id);
});

it('la vendedora vende solo la chompa de un exterior: cobra la chompa y queda un pantalón suelto', function () {
    definirPartesDelExterior($this);
    $this->actingAs(User::factory()->conRol(RolUsuario::VENDEDOR)->create());

    Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$this->exterior->modelo_id)
        ->assertSee('Vender solo una parte')
        ->call('alternarSoloUnaParte')
        ->call('tocarTalla', $this->t34->id)
        ->assertNotified('Elige primero qué parte se lleva.')
        ->call('elegirParte', 0)
        ->call('tocarTalla', $this->t34->id)
        ->assertSet('lista.0.nombre', 'Chompa')
        ->assertSet('lista.0.precio', '10,00')
        ->assertSee('$10,00')
        ->call('cobrar');

    expect(Venta::query()->sole()->total)->toBe('10.00')
        ->and(($this->stock)($this->exterior))->toBe(2.0)
        ->and(($this->stock)($this->pantalon))->toBe(1.0)
        ->and(($this->stock)($this->chompa))->toBe(0.0);
});

it('pedir una chompa sin sueltas la saca de un exterior automáticamente', function () {
    definirPartesDelExterior($this);
    $this->actingAs(User::factory()->conRol(RolUsuario::VENDEDOR)->create());

    Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$this->chompa->modelo_id)
        ->call('tocarTalla', $this->t34->id)
        ->assertSet('lista.0.desarmar_sku_id', $this->exterior->id)
        ->call('cobrar');

    expect(($this->stock)($this->exterior))->toBe(2.0)
        ->and(($this->stock)($this->pantalon))->toBe(1.0);
});

it('el pantalón suelto se vende normal, sin desarmar otro exterior', function () {
    definirPartesDelExterior($this);
    app(InventarioService::class)->registrar($this->pantalon, TipoMovimientoInventario::AJUSTE, 1, now(), $this->admin);
    $this->actingAs(User::factory()->conRol(RolUsuario::VENDEDOR)->create());

    Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$this->pantalon->modelo_id)
        ->call('tocarTalla', $this->t34->id)
        ->assertSet('lista.0.desarmar_sku_id', null)
        ->call('cobrar');

    expect(($this->stock)($this->exterior))->toBe(3.0)
        ->and(($this->stock)($this->pantalon))->toBe(0.0);
});

it('en inventario se ven las piezas sin su par y se arma el exterior', function () {
    definirPartesDelExterior($this);
    app(InventarioService::class)->registrar($this->pantalon, TipoMovimientoInventario::AJUSTE, 1, now(), $this->admin);
    $this->actingAs($this->admin);

    Livewire::test(Inventario::class)
        ->call('elegirColegio', $this->colegio->id)
        ->assertSee('Piezas sin su par')
        ->assertSee('Armar exterior')
        ->call('armar', $this->exterior->id)
        ->assertNotified()
        ->assertDontSee('Piezas sin su par');

    expect(($this->stock)($this->exterior))->toBe(4.0)
        ->and(($this->stock)($this->pantalon))->toBe(0.0);
});

it('armar solo acepta productos de la lista de piezas sin su par', function () {
    definirPartesDelExterior($this);
    $this->actingAs($this->admin);

    Livewire::test(Inventario::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('armar', $this->exterior->id);

    expect(($this->stock)($this->exterior))->toBe(3.0);
});
