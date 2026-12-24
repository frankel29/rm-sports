<?php

/*
 * Archivo: tests/Feature/Revision/CasosFaltantesTest.php
 *
 * Casos automáticos (A) de docs/pruebas/casos-de-prueba.md que no tenían test.
 */

use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Models\MovimientoInventario;
use App\Domain\Materiales\Models\Material;
use App\Domain\Materiales\Models\Proveedor;
use App\Domain\Materiales\Services\PrecioMaterialService;
use App\Domain\Ventas\Models\DemandaNoAtendida;
use App\Domain\Ventas\Services\CatalogoVentaService;
use App\Filament\Pages\Inventario;
use App\Filament\Resources\Colegios\Pages\EditColegio;
use App\Filament\Resources\Materials\Pages\ListMaterials;
use App\Filament\Resources\Modelos\Pages\CreateModelo;
use App\Filament\Resources\Modelos\Pages\EditModelo;
use App\Filament\Resources\Modelos\RelationManagers\SkusRelationManager;
use App\Filament\Resources\Proveedors\Pages\ListProveedors;
use App\Filament\Resources\Tallas\Pages\ListTallas;
use App\Filament\Vender\Pages\Vender;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Revision\Escenario;

pest()->group('revision');
uses(Escenario::class);

beforeEach(fn () => $this->montar());

it('CAT-02: corregir el nombre de un colegio conserva su código', function () {
    $codigo = $this->colegio->codigo;
    Livewire::actingAs($this->adminRm)->test(EditColegio::class, ['record' => $this->colegio->getRouteKey()])
        ->fillForm(['nombre' => 'Unidad Educativa Hermano Miguel de Latacunga'])->call('save')->assertHasNoFormErrors();

    expect($this->colegio->fresh())->codigo->toBe($codigo)->nombre->toBe('Unidad Educativa Hermano Miguel de Latacunga');
});

it('CAT-05: la lista de tallas sale de menor a mayor', function () {
    [$t44, $t8, $t28] = [$this->laTalla('44'), $this->laTalla('8'), $this->laTalla('28')];

    Livewire::actingAs($this->general)->test(ListTallas::class)->assertCanSeeTableRecords([$t8, $t28, $t44], inOrder: true);
});

it('PRO-03: "de 2 en 2" con tallas que no son un número da un error claro y no guarda', function () {
    [$a, $b] = [$this->laTalla('4-6'), $this->laTalla('8-10')];
    $prenda = Prenda::query()->create(['nombre' => 'Medias', 'categoria' => 'ESCOLAR']);

    Livewire::actingAs($this->adminRm)->test(CreateModelo::class)
        ->fillForm(['colegio_id' => $this->colegio->id, 'prenda_id' => $prenda->id, 'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $this->rm->id,
            'talla_desde_id' => $a->id, 'talla_hasta_id' => $b->id, 'talla_paso' => 2])
        ->call('create')->assertHasFormErrors();

    expect($prenda->modelos()->count())->toBe(0);
});

it('PRO-09: una talla que ya no se vende desaparece de Inventario y de la venta', function () {
    $chompa = $this->producto('Chompa', $this->rm);
    $this->sku($chompa, '34', 20, 5);
    $apagada = $this->sku($chompa, '36', 20, 5);
    Livewire::actingAs($this->adminRm)->test(SkusRelationManager::class, ['ownerRecord' => $chompa, 'pageClass' => EditModelo::class])
        ->callTableAction('edit', $apagada, data: ['activo' => false])->assertHasNoTableActionErrors();

    $inventario = Livewire::actingAs($this->adminRm)->test(Inventario::class)->call('elegirColegio', $this->colegio->id)->instance()->productos;
    expect(array_column($inventario[0]['tallas'], 'talla'))->toBe(['34'])
        ->and(array_column(app(CatalogoVentaService::class)->productos($this->colegio)[0]['tallas'], 'talla'))->toBe(['34']);
});

it('INV-04: en "Llegó mercadería" un 0 se ignora', function () {
    $chompa = $this->producto('Chompa', $this->rm);
    [$a, $b] = [$this->sku($chompa, '34', 20, 5), $this->sku($chompa, '36', 20, 5)];
    Livewire::actingAs($this->adminRm)->test(Inventario::class)->call('elegirColegio', $this->colegio->id)->call('irA', 'llego')
        ->call('elegirProducto', $chompa->id)->set('cantidades', [$a->id => '0', $b->id => '3'])->call('guardar');

    expect($this->stockDe($a))->toBe(5.0)->and($this->stockDe($b))->toBe(8.0)
        ->and(MovimientoInventario::query()->where('sku_id', $a->id)->count())->toBe(1);
});

it('VEN-08: un producto sin precio avisa y no se agrega a la lista', function () {
    $sku = $this->sku($this->producto('Chompa', $this->rm));

    Livewire::actingAs($this->vendedor)->test(Vender::class)->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$sku->modelo_id)->call('tocarTalla', $sku->talla_id)
        ->assertNotified('Chompa talla 34 no tiene precio. Avisa al administrador.')->assertSet('lista', []);
});

it('CAM-04 y DEM-02: el Interior no se cambia, y "No había" anota sus piezas', function () {
    $piezas = [$this->producto('Camiseta', $this->rm), $this->producto('Pantaloneta', $this->rm)];
    foreach ($piezas as $pieza) {
        $this->sku($pieza, '34', 6);
    }
    $kit = $this->conjunto('Interior', $this->rm, $piezas);
    $pantalla = Livewire::actingAs($this->vendedor)->test(Vender::class)->call('elegirColegio', $this->colegio->id);
    expect(collect($pantalla->instance()->productosCambio())->contains('es_conjunto', true))->toBeFalse();

    $pantalla->call('alternarNoHabia')->call('elegirProducto', 'k'.$kit->id)->call('tocarTalla', $this->laTalla('34')->id);
    expect(DemandaNoAtendida::query()->withoutGlobalScopes()->pluck('nota')->all())->toBe(['Pedían Interior', 'Pedían Interior']);
});

it('CR-09: el administrador RM y el general ven lo mismo en la pantalla de venta', function () {
    $this->sku($this->producto('Exterior', $this->rm), '34', 20, 5);
    $this->sku($this->producto('Saco', $this->gl), '40', 25, 3);
    $ver = fn ($quien) => Livewire::actingAs($quien)->test(Vender::class)->call('elegirColegio', $this->colegio->id)->instance()->productos();

    expect($ver($this->adminRm))->toEqual($ver($this->general))->toHaveCount(2);
});

it('LIN-01: Materiales y Proveedores muestran al administrador RM solo lo suyo', function () {
    $material = fn ($nombre, $linea) => Material::query()->create(['nombre' => $nombre, 'tipo' => 'TELA', 'unidad' => 'M', 'responsable_id' => $linea->id]);
    $proveedor = fn ($nombre, $linea) => Proveedor::query()->create(['nombre' => $nombre, 'responsable_id' => $linea?->id]);
    [$m1, $m2] = [$material('Jersey', $this->rm), $material('Lana', $this->gl)];
    [$p1, $p2, $p3] = [$proveedor('Telas Uno', $this->rm), $proveedor('Lanas Dos', $this->gl), $proveedor('Compartido', null)];

    Livewire::actingAs($this->adminRm)->test(ListMaterials::class)->assertCanSeeTableRecords([$m1])->assertCanNotSeeTableRecords([$m2]);
    Livewire::actingAs($this->adminRm)->test(ListProveedors::class)->assertCanSeeTableRecords([$p1, $p3])->assertCanNotSeeTableRecords([$p2]);
});

it('MAT-01 y MAT-03: código del material, y un precio nuevo cierra el anterior', function () {
    $tela = Material::query()->create(['nombre' => 'Gabardina', 'color' => 'Azul', 'tipo' => 'TELA', 'unidad' => 'M', 'responsable_id' => $this->rm->id]);
    $viejo = app(PrecioMaterialService::class)->registrar($tela, 4, Carbon::parse('2026-11-01'));
    app(PrecioMaterialService::class)->registrar($tela, 5, Carbon::parse('2026-12-01'));

    expect($tela->codigo)->toBe('TELA-GABARDINA-AZUL')->and($viejo->fresh()->vigente_hasta->toDateString())->toBe('2026-11-30');
});

it('KAR-02: la base impide devolver dos veces el mismo movimiento (dos personas anulan a la vez)', function () {
    $movimiento = MovimientoInventario::query()->where('sku_id', $this->sku($this->producto('Chompa', $this->rm), '34', 20, 5)->id)->first();
    $reverso = fn () => MovimientoInventario::query()->create(['sku_id' => $movimiento->sku_id, 'tipo' => TipoMovimientoInventario::REVERSO, 'cantidad' => -5,
        'fecha_hecho' => today(), 'user_id' => $this->general->id, 'origen' => 'CAPTURA', 'movimiento_reversado_id' => $movimiento->id]);
    $reverso();

    expect(fn () => DB::transaction($reverso))->toThrow(QueryException::class);
});
