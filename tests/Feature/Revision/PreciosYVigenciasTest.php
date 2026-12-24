<?php

/*
 * Archivo: tests/Feature/Revision/PreciosYVigenciasTest.php
 *
 * Revisión 2: precios, costos, IVA y tarifas con vigencia. Cada test describe
 * lo correcto; si falla, el hallazgo REV-xx queda confirmado.
 */

use App\Domain\Catalogo\Models\PrecioVenta;
use App\Domain\Catalogo\Services\ConfiguracionIvaService;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Materiales\Models\Material;
use App\Domain\Materiales\Services\PrecioMaterialService;
use App\Domain\Ventas\Services\CatalogoVentaService;
use App\Domain\Ventas\Services\VentaService;
use App\Filament\RelationManagers\PreciosVentaRelationManager;
use App\Filament\Resources\Kits\Pages\EditKit;
use App\Filament\Resources\Kits\RelationManagers\PreciosEnConjuntoRelationManager;
use App\Filament\Resources\Materials\Pages\EditMaterial;
use App\Filament\Resources\Materials\RelationManagers\PreciosRelationManager;
use App\Filament\Resources\Skus\Pages\EditSku;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Feature\Revision\Escenario;

pest()->group('revision');
uses(Escenario::class);

beforeEach(fn () => $this->montar());

it('CFG-02: un precio sin IVA se cobra con el IVA de hoy, igual que lo que muestra la pantalla', function () {
    $iva = app(ConfiguracionIvaService::class);
    $iva->registrar(12, Carbon::parse('2025-01-01'));
    $sku = $this->sku($this->producto('Camiseta', $this->rm));
    app(PrecioVentaService::class)->registrar($sku, 10, false, Carbon::parse('2026-01-01'), $this->rm);
    $iva->registrar(15, Carbon::parse('2026-06-01'));

    $mostrado = app(CatalogoVentaService::class)->productos($this->colegio)[0]['tallas'][0]['precio'];
    $cobrado = app(VentaService::class)->cotizar([['sku_id' => $sku->id]])['total'];

    expect($mostrado)->toBe('11.50')->and($cobrado)->toBe('11.50');
});

it('borrar un error de hoy no deja dos precios abiertos a la vez', function () {
    $precios = app(PrecioVentaService::class);
    $sku = $this->sku($this->producto('Camiseta', $this->rm), precio: 6);
    $error = $precios->registrar($sku, 65, true, Carbon::today(), $this->rm);
    $precios->registrar($sku, 7, true, Carbon::tomorrow(), $this->rm);

    Livewire::actingAs($this->general)
        ->test(PreciosVentaRelationManager::class, ['ownerRecord' => $sku, 'pageClass' => EditSku::class])
        ->callTableAction('delete', $error);

    expect($error->fresh())->toBeNull()
        ->and(PrecioVenta::query()->whereNull('vigente_hasta')->count())->toBe(1);
});

it('forzar "Borrar (error de hoy)" sobre un precio viejo no borra nada', function () {
    $sku = $this->sku($this->producto('Camiseta', $this->rm));
    $this->travel(-3)->days();
    $viejo = app(PrecioVentaService::class)->registrar($sku, 6, true, Carbon::today(), $this->rm);
    $this->travelBack();

    $pagina = Livewire::actingAs($this->adminRm)
        ->test(PreciosVentaRelationManager::class, ['ownerRecord' => $sku, 'pageClass' => EditSku::class]);
    try {
        $pagina->call('mountTableAction', 'delete', (string) $viejo->id)->call('callMountedTableAction');
    } catch (Throwable) {
        // Rechazarlo con un error también vale: importa que no se borre.
    }

    expect($viejo->fresh())->not->toBeNull();
});

it('borrar un precio de talla no reabre el de otra talla ni el de otro producto', function () {
    $precios = app(PrecioVentaService::class);
    $modelo = $this->producto('Camiseta', $this->rm);
    [$a, $b] = [$this->sku($modelo, '34', 6), $this->sku($modelo, '36', 6)];
    $precios->registrar($b, 8, true, Carbon::today(), $this->rm);
    $error = $precios->registrar($a, 65, true, Carbon::today(), $this->rm);

    Livewire::actingAs($this->adminRm)
        ->test(PreciosVentaRelationManager::class, ['ownerRecord' => $a, 'pageClass' => EditSku::class])
        ->callTableAction('delete', $error);

    expect($precios->vigente($a)->precio)->toBe('6.00')
        ->and($precios->vigente($b)->precio)->toBe('8.00')
        ->and($b->preciosVenta()->whereNull('vigente_hasta')->count())->toBe(1);
});

// Regla nueva (arreglos de la guía, 2026-12-23): un precio puesto HOY se
// corrige registrándolo otra vez; chocar con uno de OTRO día sigue avisando.
it('registrar dos precios el mismo día en una talla corrige el de hoy, sin pantalla de error', function () {
    $sku = $this->sku($this->producto('Camiseta', $this->rm), precio: 6, desde: today()->toDateString());

    Livewire::actingAs($this->adminRm)
        ->test(PreciosVentaRelationManager::class, ['ownerRecord' => $sku, 'pageClass' => EditSku::class])
        ->callTableAction('registrarPrecio', data: ['precio' => 7, 'vigente_desde' => today()->toDateString(), 'responsable_id' => $this->rm->id])
        ->assertHasNoTableActionErrors();

    expect($sku->preciosVenta()->count())->toBe(1)
        ->and($sku->preciosVenta()->first()->precio)->toBe('7.00');
});

it('chocar con un precio registrado otro día avisa, no rompe la pantalla', function () {
    $this->travel(-2)->days();
    $sku = $this->sku($this->producto('Camiseta', $this->rm), precio: 6, desde: today()->addDays(5)->toDateString());
    $this->travelBack();

    Livewire::actingAs($this->adminRm)
        ->test(PreciosVentaRelationManager::class, ['ownerRecord' => $sku, 'pageClass' => EditSku::class])
        ->callTableAction('registrarPrecio', data: ['precio' => 7, 'vigente_desde' => today()->addDays(3)->toDateString(), 'responsable_id' => $this->rm->id])
        ->assertNotified();

    expect($sku->preciosVenta()->count())->toBe(1);
});

it('registrar dos precios el mismo día en un material avisa, no rompe la pantalla', function () {
    $material = Material::query()->create(['nombre' => 'Gabardina', 'tipo' => 'TELA', 'unidad' => 'M', 'responsable_id' => $this->rm->id]);
    app(PrecioMaterialService::class)->registrar($material, 4, Carbon::today());

    Livewire::actingAs($this->adminRm)
        ->test(PreciosRelationManager::class, ['ownerRecord' => $material, 'pageClass' => EditMaterial::class])
        ->callTableAction('registrarPrecio', data: ['precio' => 5, 'vigente_desde' => today()->toDateString()])
        ->assertNotified();
});

it('CON-06: el administrador RM fija el precio de las medias de GL dentro de su Interior', function () {
    $kit = $this->conjunto('Interior', $this->rm, [$this->producto('Camiseta', $this->rm), $this->producto('Medias', $this->gl)]);
    $medias = $kit->componentes()->latest('id')->first();

    Livewire::actingAs($this->adminRm)
        ->test(PreciosEnConjuntoRelationManager::class, ['ownerRecord' => $kit, 'pageClass' => EditKit::class])
        ->callTableAction('fijarPrecio', $medias, data: ['precio' => 1.5, 'vigente_desde' => today()->toDateString()]);

    expect($medias->preciosVenta()->count())->toBe(1);
});

it('fijar dos veces el mismo día el precio de una pieza del conjunto corrige el de hoy, sin pantalla de error', function () {
    $kit = $this->conjunto('Interior', $this->rm, [$this->producto('Camiseta', $this->rm), $this->producto('Medias', $this->gl)]);
    $medias = $kit->componentes()->latest('id')->first();
    app(PrecioVentaService::class)->registrar($medias, 15, true, Carbon::today(), $this->rm);

    Livewire::actingAs($this->adminRm)
        ->test(PreciosEnConjuntoRelationManager::class, ['ownerRecord' => $kit, 'pageClass' => EditKit::class])
        ->callTableAction('fijarPrecio', $medias, data: ['precio' => 1.5, 'vigente_desde' => today()->toDateString()])
        ->assertHasNoTableActionErrors();

    expect(app(PrecioVentaService::class)->vigente($medias)->precio)->toBe('1.50');
});

it('no acepta un precio de venta negativo', function () {
    $sku = $this->sku($this->producto('Camiseta', $this->rm));

    Livewire::actingAs($this->adminRm)
        ->test(PreciosVentaRelationManager::class, ['ownerRecord' => $sku, 'pageClass' => EditSku::class])
        ->callTableAction('registrarPrecio', data: ['precio' => -5, 'vigente_desde' => today()->toDateString(), 'responsable_id' => $this->rm->id])
        ->assertHasTableActionErrors(['precio']);
});

it('un producto corregido de GL a RM conserva su precio para el administrador RM', function () {
    $modelo = $this->producto('Exterior', $this->gl);
    $sku = $this->sku($modelo, precio: 18);
    $modelo->update(['responsable_id' => $this->rm->id]);

    $this->actingAs($this->adminRm);

    expect(app(PrecioVentaService::class)->vigente($sku)?->precio)->toBe('18.00');
});

it('un producto corregido de GL a RM: el precio nuevo del administrador RM cierra el anterior', function () {
    $modelo = $this->producto('Exterior', $this->gl);
    $sku = $this->sku($modelo, precio: 18);
    $modelo->update(['responsable_id' => $this->rm->id]);

    $this->actingAs($this->adminRm);
    app(PrecioVentaService::class)->registrar($sku, 20, true, Carbon::today(), $this->rm);

    expect(PrecioVenta::query()->withoutGlobalScopes()->whereNull('vigente_hasta')->count())->toBe(1);
});

it('un precio con fecha futura mal escrito se puede corregir al día siguiente', function () {
    $sku = $this->sku($this->producto('Camiseta', $this->rm), precio: 6);
    $futuro = app(PrecioVentaService::class)->registrar($sku, 65, true, Carbon::today()->addDays(20), $this->rm);
    $this->travel(1)->days();

    $pagina = Livewire::actingAs($this->adminRm)
        ->test(PreciosVentaRelationManager::class, ['ownerRecord' => $sku, 'pageClass' => EditSku::class]);

    $pagina->assertTableActionVisible('delete', $futuro);
});
