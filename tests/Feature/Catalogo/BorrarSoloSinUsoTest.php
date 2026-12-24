<?php

/*
 * Archivo: tests/Feature/Catalogo/BorrarSoloSinUsoTest.php
 *
 * Tests: lo que ya se usó no se borra (regla 18) y lo que no se usó se borra
 * con sus dependientes (producto, colegio, conjunto).
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\PrecioVenta;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Enums\RolUsuario;
use App\Filament\Resources\Modelos\Pages\EditModelo;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    $this->admin = User::factory()->conRol(RolUsuario::ADMIN)->create();
    $this->colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    $prenda = Prenda::query()->create(['nombre' => 'Exterior', 'categoria' => 'DEPORTIVO']);
    $this->modelo = Modelo::query()->create(['colegio_id' => $this->colegio->id, 'prenda_id' => $prenda->id, 'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $this->rm->id]);
    $this->sku = Sku::query()->create(['modelo_id' => $this->modelo->id, 'talla_id' => Talla::query()->create(['codigo' => '34', 'orden' => 34, 'tipo' => 'NUMERICA'])->id]);
    app(PrecioVentaService::class)->registrar($this->sku, 18, true, Carbon::parse('2026-01-01'), $this->rm);
    $this->actingAs($this->admin);
});

it('un producto con inventario no se borra y se explica por qué', function () {
    app(InventarioService::class)->registrar($this->sku, TipoMovimientoInventario::INVENTARIO_INICIAL, 3, now(), $this->admin);

    Livewire::test(EditModelo::class, ['record' => $this->modelo->getRouteKey()])
        ->callAction(DeleteAction::class)
        ->assertNotified('Este producto ya tiene ventas o inventario: desactívalo en vez de borrarlo.');

    expect($this->modelo->fresh())->not->toBeNull();
});

it('un producto sin uso se borra con sus tallas y precios', function () {
    Livewire::test(EditModelo::class, ['record' => $this->modelo->getRouteKey()])
        ->callAction(DeleteAction::class);

    expect(Modelo::query()->count())->toBe(0)
        ->and(Sku::query()->count())->toBe(0)
        ->and(PrecioVenta::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('un colegio con productos no se borra', function () {
    expect($this->colegio->delete())->toBeFalse()
        ->and($this->colegio->fresh())->not->toBeNull();
});

it('un conjunto sin ventas se borra sin dejar precios sueltos', function () {
    $kit = Kit::query()->create(['colegio_id' => $this->colegio->id, 'nombre' => 'Interior', 'responsable_id' => $this->rm->id]);
    $componente = $kit->componentes()->create(['modelo_id' => $this->modelo->id, 'cantidad' => 1]);
    app(PrecioVentaService::class)->registrar($kit, 13.5, true, Carbon::parse('2026-01-01'), $this->rm);
    app(PrecioVentaService::class)->registrar($componente, 1.5, true, Carbon::parse('2026-01-01'), $this->rm);

    $kit->delete();

    expect(PrecioVenta::query()->withoutGlobalScopes()->where('vendible_type', '!=', (new Sku)->getMorphClass())->count())->toBe(0);
});
