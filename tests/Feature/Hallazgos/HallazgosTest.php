<?php

/*
 * Archivo: tests/Feature/Hallazgos/HallazgosTest.php
 *
 * Tests de los hallazgos de docs/pruebas/bugs-hallados.md. Cada test describe
 * el comportamiento CORRECTO: si falla, el bug está confirmado; cuando se
 * arregle, pasa. Grupo "hallazgos": para correr la suite sin ellos,
 *   php vendor/bin/pest --exclude-group=hallazgos
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\ConfiguracionIva;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Costeo\Models\TarifaManoObra;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Inventario\Services\PiezasSueltasService;
use App\Domain\Materiales\Models\Material;
use App\Domain\Materiales\Services\CostoCompraService;
use App\Domain\Materiales\Services\PrecioMaterialService;
use App\Domain\Ventas\Services\CatalogoVentaService;
use App\Enums\RolUsuario;
use App\Filament\RelationManagers\PreciosVentaRelationManager;
use App\Filament\Resources\Colegios\Pages\CreateColegio;
use App\Filament\Resources\ConfiguracionIvas\Pages\CreateConfiguracionIva;
use App\Filament\Resources\Kits\Pages\EditKit;
use App\Filament\Resources\Materials\Pages\EditMaterial;
use App\Filament\Resources\Materials\RelationManagers\PreciosRelationManager;
use App\Filament\Resources\Modelos\Pages\EditModelo;
use App\Filament\Resources\Modelos\Pages\ListModelos;
use App\Filament\Resources\Modelos\RelationManagers\CostosCompraRelationManager;
use App\Filament\Resources\Prendas\Pages\CreatePrenda;
use App\Filament\Resources\Skus\Pages\EditSku;
use App\Filament\Resources\Tallas\Pages\EditTalla;
use App\Filament\Resources\TarifaManoObras\Pages\CreateTarifaManoObra;
use App\Models\User;
use App\Support\AlcanceResponsable;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

pest()->group('hallazgos');

beforeEach(function () {
    $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    $this->gl = Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'GL']);
    $this->general = User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => null]);
    $this->adminRm = User::factory()->conRol(RolUsuario::VENDEDOR, RolUsuario::ADMIN)->create(['responsable_id' => $this->rm->id]);
    $this->colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    $this->t34 = Talla::query()->create(['codigo' => '34', 'orden' => 34, 'tipo' => 'NUMERICA']);

    $this->producto = fn (string $nombre, Responsable $linea, string $tipo = 'FABRICADO') => Modelo::query()->create([
        'colegio_id' => $this->colegio->id,
        'prenda_id' => (Prenda::query()->where('nombre', $nombre)->first()
            ?? Prenda::query()->create(['nombre' => $nombre, 'categoria' => 'DEPORTIVO']))->id,
        'tipo_abastecimiento' => $tipo,
        'responsable_id' => $linea->id,
    ]);
    $this->talla = fn (Modelo $m) => Sku::query()->create(['modelo_id' => $m->id, 'talla_id' => $this->t34->id]);
});

// BUG-01 / CR-04 -------------------------------------------------------------

it('BUG-01: el administrador RM encuentra el Exterior en Productos', function () {
    $exterior = ($this->producto)('Exterior', $this->rm);
    $exterior->partes()->createMany([
        ['parte_modelo_id' => ($this->producto)('Chompa', $this->rm)->id],
        ['parte_modelo_id' => ($this->producto)('Pantalón', $this->rm)->id],
    ]);

    Livewire::actingAs($this->adminRm)->test(ListModelos::class)
        ->assertCanSeeTableRecords([$exterior]);
});

// BUG-02 / CR-10 -------------------------------------------------------------

it('BUG-02: el stock no cambia si el producto se corrige de línea después del conteo', function () {
    $exterior = ($this->producto)('Exterior', $this->gl);
    $sku = ($this->talla)($exterior);
    app(InventarioService::class)->registrar($sku, TipoMovimientoInventario::INVENTARIO_INICIAL, 10, Carbon::today(), $this->general);

    $exterior->update(['responsable_id' => $this->rm->id]); // el administrador general corrige la línea

    $this->actingAs($this->adminRm);
    expect(app(InventarioService::class)->stock($sku))->toBe(10.0);
});

// BUG-03 ---------------------------------------------------------------------

it('BUG-03: un precio de venta de días anteriores no se edita ni se borra', function () {
    $sku = ($this->talla)(($this->producto)('Camiseta', $this->rm));
    $this->travel(-3)->days();
    $precio = app(PrecioVentaService::class)->registrar($sku, 6.5, true, Carbon::today(), $this->rm);
    $this->travelBack();

    Livewire::actingAs($this->general)
        ->test(PreciosVentaRelationManager::class, ['ownerRecord' => $sku, 'pageClass' => EditSku::class])
        ->assertTableActionDoesNotExist('edit')
        ->assertTableActionHidden('delete', $precio);
});

it('BUG-03: un precio mal escrito hoy se borra y el anterior vuelve a estar vigente', function () {
    $sku = ($this->talla)(($this->producto)('Camiseta', $this->rm));
    $servicio = app(PrecioVentaService::class);
    $this->travel(-3)->days();
    $anterior = $servicio->registrar($sku, 6.5, true, Carbon::today(), $this->rm);
    $this->travelBack();
    $error = $servicio->registrar($sku, 65, true, Carbon::today(), $this->rm);

    Livewire::actingAs($this->general)
        ->test(PreciosVentaRelationManager::class, ['ownerRecord' => $sku, 'pageClass' => EditSku::class])
        ->callTableAction('delete', $error);

    expect($error->fresh())->toBeNull()
        ->and($anterior->fresh()->vigente_hasta)->toBeNull()
        ->and($servicio->vigente($sku)->precio)->toBe('6.50');
});

it('BUG-03: un precio de material ya registrado no se edita ni se borra', function () {
    $material = Material::query()->create(['nombre' => 'Gabardina', 'tipo' => 'TELA', 'unidad' => 'M', 'responsable_id' => $this->rm->id]);
    $this->travel(-3)->days();
    $precio = app(PrecioMaterialService::class)->registrar($material, 4.2, Carbon::today());
    $this->travelBack();

    Livewire::actingAs($this->general)
        ->test(PreciosRelationManager::class, ['ownerRecord' => $material, 'pageClass' => EditMaterial::class])
        ->assertTableActionDoesNotExist('edit')
        ->assertTableActionHidden('delete', $precio);
});

it('BUG-03: un costo de compra nuevo cierra el anterior y no se edita ni se borra', function () {
    $comprado = ($this->producto)('Camisa', $this->gl, 'COMPRADO');
    $this->travel(-3)->days();
    $anterior = app(CostoCompraService::class)->registrar($comprado, 5, Carbon::parse('2026-11-01'), $this->gl);
    $this->travelBack();

    Livewire::actingAs($this->general)
        ->test(CostosCompraRelationManager::class, ['ownerRecord' => $comprado, 'pageClass' => EditModelo::class])
        ->assertTableActionDoesNotExist('edit')
        ->assertTableActionHidden('delete', $anterior)
        ->callTableAction('create', data: [
            'costo' => 6, 'vigente_desde' => '2026-12-01', 'responsable_id' => $this->gl->id,
        ]);

    expect($anterior->fresh()->vigente_hasta?->toDateString())->toBe('2026-11-30');
});

it('BUG-03: registrar un IVA nuevo cierra la vigencia del anterior', function () {
    $anterior = ConfiguracionIva::query()->create(['porcentaje' => 12, 'vigente_desde' => '2024-01-01']);

    Livewire::actingAs($this->general)->test(CreateConfiguracionIva::class)
        ->fillForm(['porcentaje' => 15, 'vigente_desde' => '2026-04-01'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect($anterior->fresh()->vigente_hasta?->toDateString())->toBe('2026-03-31');
});

// BUG-04 / LIN-04 ------------------------------------------------------------

it('BUG-04: el administrador RM guarda el Interior que lleva medias de GL sin perder piezas', function () {
    $interior = Kit::query()->create(['colegio_id' => $this->colegio->id, 'nombre' => 'Interior', 'responsable_id' => $this->rm->id]);
    $interior->componentes()->create(['modelo_id' => ($this->producto)('Camiseta', $this->rm)->id, 'cantidad' => 1]);
    $interior->componentes()->create(['modelo_id' => ($this->producto)('Medias', $this->gl)->id, 'cantidad' => 1]);

    Livewire::actingAs($this->adminRm)->test(EditKit::class, ['record' => $interior->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($interior->componentes()->count())->toBe(2);
});

// BUG-05 / VEN-12 ------------------------------------------------------------

it('BUG-05: la pantalla de venta de un admin RM ve al instante lo que se movió de GL', function () {
    $medias = ($this->producto)('Medias', $this->gl);
    $sku = ($this->talla)($medias);
    app(PrecioVentaService::class)->registrar($sku, 2, true, Carbon::today(), $this->gl);

    $this->actingAs($this->adminRm);
    $quedan = fn () => collect(app(CatalogoVentaService::class)->productos($this->colegio))
        ->firstWhere('clave', 'm'.$medias->id)['tallas'][0]['quedan'];

    expect($quedan())->toBe(0.0);

    // Otra persona cuenta 5 medias (movimiento de GL).
    AlcanceResponsable::ignorar(fn () => app(InventarioService::class)
        ->registrar($sku, TipoMovimientoInventario::INVENTARIO_INICIAL, 5, Carbon::today(), $this->general));

    expect($quedan())->toBe(5.0);
});

// BUG-06 / MAT-05 ------------------------------------------------------------

it('BUG-06: borrar un material con precio no rompe la pantalla: se explica y se conserva', function () {
    $material = Material::query()->create(['nombre' => 'Gabardina', 'tipo' => 'TELA', 'unidad' => 'M', 'responsable_id' => $this->rm->id]);
    app(PrecioMaterialService::class)->registrar($material, 4.2, Carbon::today());

    Livewire::actingAs($this->general)->test(EditMaterial::class, ['record' => $material->getRouteKey()])
        ->callAction('delete');

    expect(Material::query()->whereKey($material->id)->exists())->toBeTrue();
});

// BUG-07 / LIN-08 ------------------------------------------------------------

it('BUG-07: piezas sin su par carga aunque una pieza sea de la otra línea', function () {
    $exterior = ($this->producto)('Exterior', $this->rm);
    $chompa = ($this->producto)('Chompa', $this->rm);
    $pantalon = ($this->producto)('Pantalón', $this->gl);
    $exterior->partes()->createMany([['parte_modelo_id' => $chompa->id], ['parte_modelo_id' => $pantalon->id]]);
    ($this->talla)($exterior);
    $skuPantalon = ($this->talla)($pantalon);
    app(InventarioService::class)->registrar($skuPantalon, TipoMovimientoInventario::DESARME, 1, Carbon::today(), $this->general);

    $this->actingAs($this->adminRm);

    expect(fn () => app(PiezasSueltasService::class)->sinSuPar($this->colegio->id))->not->toThrow(Throwable::class);
});

// BUG-09 / DAT-01 ------------------------------------------------------------

it('BUG-09: no deja crear otra vez un colegio que ya existe (con o sin "Unidad Educativa")', function () {
    Livewire::actingAs($this->adminRm)->test(CreateColegio::class)
        ->fillForm(['nombre' => 'hermano miguel'])
        ->call('create')
        ->assertHasFormErrors(['nombre']);

    expect(Colegio::query()->count())->toBe(1);
});

// BUG-10 / DAT-02 ------------------------------------------------------------

it('BUG-10: no deja crear otra vez un tipo de prenda que ya existe', function () {
    Prenda::query()->create(['nombre' => 'Chompa del Diario', 'categoria' => 'ESCOLAR']);

    Livewire::actingAs($this->adminRm)->test(CreatePrenda::class)
        ->fillForm(['nombre' => 'chompa del diario', 'categoria' => 'ESCOLAR'])
        ->call('create')
        ->assertHasFormErrors(['nombre']);

    expect(Prenda::query()->count())->toBe(1);
});

// BUG-03 / MAT-06 ------------------------------------------------------------

it('BUG-03: una tarifa nueva cierra la anterior de la misma operación', function () {
    $prenda = Prenda::query()->create(['nombre' => 'Chompa', 'categoria' => 'DEPORTIVO']);
    $datos = ['prenda_id' => $prenda->id, 'operacion' => 'Costura', 'forma_pago' => 'POR_PRENDA', 'responsable_id' => $this->rm->id];

    $crear = fn (array $extra) => Livewire::actingAs($this->general)->test(CreateTarifaManoObra::class)
        ->fillForm([...$datos, ...$extra])
        ->call('create');

    $crear(['valor' => 1.5, 'vigente_desde' => '2026-11-01'])->assertHasNoFormErrors();
    $crear(['valor' => 1.8, 'vigente_desde' => '2026-12-01'])->assertHasNoFormErrors();
    $crear(['valor' => 2, 'vigente_desde' => '2026-10-01'])->assertNotified('No se guardó');

    $tarifas = TarifaManoObra::query()->orderBy('vigente_desde')->get();
    expect($tarifas)->toHaveCount(2)
        ->and($tarifas[0]->vigente_hasta?->toDateString())->toBe('2026-11-30')
        ->and($tarifas[1]->vigente_hasta)->toBeNull();
});

// BUG-08 / DAT-04 ------------------------------------------------------------

it('BUG-08: al abrir una talla que también usa GL, el admin RM ve un aviso pero puede guardar', function () {
    ($this->talla)(($this->producto)('Chompa', $this->rm));
    ($this->talla)(($this->producto)('Saco', $this->gl));

    Livewire::actingAs($this->adminRm)->test(EditTalla::class, ['record' => $this->t34->getRouteKey()])
        ->assertNotified('Ojo: se comparte con la otra línea')
        ->fillForm(['codigo' => '34'])
        ->call('save')
        ->assertHasNoFormErrors();
});

it('BUG-08: una talla que solo usa su propia línea no muestra aviso', function () {
    ($this->talla)(($this->producto)('Chompa', $this->rm));

    Livewire::actingAs($this->adminRm)->test(EditTalla::class, ['record' => $this->t34->getRouteKey()])
        ->assertNotNotified('Ojo: se comparte con la otra línea');
});

// BUG-11 / DAT-03 ------------------------------------------------------------

it('BUG-11: Productos marca y filtra lo que no tiene precio', function () {
    $conPrecio = ($this->producto)('Camiseta', $this->rm);
    app(PrecioVentaService::class)->registrar(($this->talla)($conPrecio), 6.5, true, Carbon::today(), $this->rm);
    $sinPrecio = ($this->producto)('Exterior', $this->rm);
    ($this->talla)($sinPrecio);

    Livewire::actingAs($this->adminRm)->test(ListModelos::class)
        ->assertSee('Falta 1 precio')
        ->filterTable('falta_precio', true)
        ->assertCanSeeTableRecords([$sinPrecio])
        ->assertCanNotSeeTableRecords([$conPrecio]);
});
