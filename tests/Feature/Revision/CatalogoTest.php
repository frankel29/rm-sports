<?php

/*
 * Archivo: tests/Feature/Revision/CatalogoTest.php
 *
 * Revisión 2: colegios, tipos de prenda, tallas, productos, conjuntos,
 * proveedores y la herramienta "Unir con…". Cada test describe lo correcto.
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\NombresCatalogo;
use App\Domain\Catalogo\Services\UnirCatalogoService;
use App\Domain\Costeo\Models\TarifaManoObra;
use App\Domain\Costeo\Services\TarifaManoObraService;
use App\Domain\Materiales\Models\CostoCompra;
use App\Domain\Materiales\Models\Material;
use App\Domain\Materiales\Models\Proveedor;
use App\Domain\Materiales\Services\CostoCompraService;
use App\Domain\Ventas\Services\CatalogoVentaService;
use App\Filament\Resources\Colegios\Pages\EditColegio;
use App\Filament\Resources\Kits\Pages\CreateKit;
use App\Filament\Resources\Modelos\Pages\CreateModelo;
use App\Filament\Resources\Modelos\Pages\EditModelo;
use App\Filament\Resources\Modelos\Pages\ListModelos;
use App\Filament\Resources\Modelos\RelationManagers\BomLineasRelationManager;
use App\Filament\Resources\Prendas\Pages\CreatePrenda;
use App\Filament\Resources\Prendas\Pages\EditPrenda;
use App\Filament\Resources\Proveedors\Pages\EditProveedor;
use App\Filament\Resources\Responsables\Pages\EditResponsable;
use App\Filament\Resources\Skus\Pages\EditSku;
use App\Filament\Resources\Tallas\Pages\CreateTalla;
use App\Filament\Resources\Tallas\Pages\EditTalla;
use App\Filament\Resources\Users\Pages\EditUser;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Feature\Revision\Escenario;

pest()->group('revision');
uses(Escenario::class);

beforeEach(fn () => $this->montar());

// Borrar lo que ya se usó (regla 18) ------------------------------------------

it('borrar una talla que usan los productos se explica, no rompe la pantalla', function () {
    $this->sku($this->producto('Chompa', $this->rm), '34');

    Livewire::actingAs($this->adminRm)
        ->test(EditTalla::class, ['record' => $this->laTalla('34')->getRouteKey()])
        ->callAction('delete');

    expect(Talla::query()->where('codigo', '34')->exists())->toBeTrue();
});

it('borrar una talla no se lleva los costos de compra registrados', function () {
    $camisa = $this->producto('Camisa', $this->gl, 'COMPRADO');
    app(CostoCompraService::class)->registrar($camisa, 5, Carbon::parse('2026-01-01'), $this->gl, $this->laTalla('36'));

    Livewire::actingAs($this->adminRm)
        ->test(EditTalla::class, ['record' => $this->laTalla('36')->getRouteKey()])
        ->callAction('delete');

    expect(CostoCompra::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('borrar un proveedor usado se explica y no lo quita de productos ni costos', function () {
    $proveedor = Proveedor::query()->create(['nombre' => 'Textiles Paz', 'responsable_id' => $this->gl->id]);
    $camisa = $this->producto('Camisa', $this->gl, 'COMPRADO');
    $camisa->update(['proveedor_id' => $proveedor->id]);
    $costo = app(CostoCompraService::class)->registrar($camisa, 5, Carbon::parse('2026-01-01'), $this->gl, proveedor: $proveedor);

    Livewire::actingAs($this->adminGl)
        ->test(EditProveedor::class, ['record' => $proveedor->getRouteKey()])
        ->callAction('delete');

    expect($costo->fresh()->proveedor_id)->toBe($proveedor->id)
        ->and($camisa->fresh()->proveedor_id)->toBe($proveedor->id);
});

it('CFG-03: borrar una línea que se usa se explica, no rompe la pantalla', function () {
    $this->producto('Chompa', $this->rm);

    Livewire::actingAs($this->general)
        ->test(EditResponsable::class, ['record' => $this->rm->getRouteKey()])
        ->callAction('delete');

    expect($this->rm->fresh())->not->toBeNull();
});

// Datos basura por los formularios --------------------------------------------

it('crear una talla que ya existe avisa en el formulario, no rompe la pantalla', function () {
    $this->laTalla('34');

    Livewire::actingAs($this->adminRm)->test(CreateTalla::class)
        ->fillForm(['codigo' => '34', 'orden' => 34, 'tipo' => 'NUMERICA'])
        ->call('create')
        ->assertHasFormErrors(['codigo']);
});

it('no deja crear dos veces el mismo producto (colegio, tipo de prenda, color y género)', function () {
    $chompa = $this->producto('Chompa', $this->rm);

    Livewire::actingAs($this->adminRm)->test(CreateModelo::class)
        ->fillForm(['colegio_id' => $this->colegio->id, 'prenda_id' => $chompa->prenda_id, 'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $this->rm->id])
        ->call('create');

    expect(Modelo::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('no deja crear dos veces el mismo conjunto en un colegio', function () {
    $pieza = $this->producto('Camiseta', $this->rm);
    $this->conjunto('Interior', $this->rm, [$pieza]);

    Livewire::actingAs($this->adminRm)->test(CreateKit::class)
        ->fillForm(['colegio_id' => $this->colegio->id, 'nombre' => 'interior', 'responsable_id' => $this->rm->id,
            'componentes' => [['modelo_id' => $pieza->id, 'cantidad' => 1]]])
        ->call('create');

    expect(Kit::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('un conjunto con una pieza de otro colegio no se guarda, o se puede vender', function () {
    $otro = Colegio::query()->create(['nombre' => 'Unidad Educativa La Salle']);
    $camiseta = $this->producto('Camiseta', $this->rm);
    $medias = $this->producto('Medias', $this->gl, colegio: $otro);
    $this->sku($camiseta, '34', 7);
    $this->sku($medias, '34', 2);

    $pagina = Livewire::actingAs($this->adminRm)->test(CreateKit::class)
        ->fillForm(['colegio_id' => $this->colegio->id, 'nombre' => 'Interior', 'responsable_id' => $this->rm->id,
            'componentes' => [['modelo_id' => $camiseta->id, 'cantidad' => 1], ['modelo_id' => $medias->id, 'cantidad' => 1]]])
        ->call('create');

    $seVende = collect(app(CatalogoVentaService::class)->productos($this->colegio))->contains('es_conjunto', true);
    expect(Kit::query()->count() === 0 || $seVende)->toBeTrue();
});

it('repetir un material en "Materiales que usa" avisa, no rompe la pantalla', function () {
    $chompa = $this->producto('Chompa', $this->rm);
    $tela = Material::query()->create(['nombre' => 'Gabardina', 'tipo' => 'TELA', 'unidad' => 'M', 'responsable_id' => $this->rm->id]);
    $linea = ['material_id' => $tela->id, 'talla_id' => $this->laTalla('34')->id, 'cantidad' => 1.2, 'unidad' => 'M'];
    $chompa->bomLineas()->create($linea);

    Livewire::actingAs($this->adminRm)
        ->test(BomLineasRelationManager::class, ['ownerRecord' => $chompa, 'pageClass' => EditModelo::class])
        ->callTableAction('create', data: $linea);

    expect($chompa->bomLineas()->count())->toBe(1);
});

it('"Crear tallas que falten" con el rango al revés avisa, no rompe la pantalla', function () {
    $chompa = $this->producto('Chompa', $this->rm);

    Livewire::actingAs($this->adminRm)->test(ListModelos::class)
        ->callTableAction('generarSkus', $chompa, data: ['talla_desde_id' => $this->laTalla('44')->id, 'talla_hasta_id' => $this->laTalla('28')->id]);

    expect($chompa->skus()->count())->toBe(0);
});

it('no deja cambiar de talla (ni de producto) una talla que ya tiene historial', function () {
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', stock: 10);

    Livewire::actingAs($this->adminRm)->test(EditSku::class, ['record' => $sku->getRouteKey()])
        ->fillForm(['talla_id' => $this->laTalla('36')->id])
        ->call('save');

    expect($sku->fresh()->talla->codigo)->toBe('34');
});

it('un correo con mayúsculas al editar un usuario se guarda en minúsculas (si no, no puede entrar)', function () {
    Livewire::actingAs($this->general)->test(EditUser::class, ['record' => $this->vendedor->getRouteKey()])
        ->fillForm(['email' => 'Vendedora@Example.com'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->vendedor->fresh()->email)->toBe('vendedora@example.com');
});

// Nombres repetidos -----------------------------------------------------------

it('reconoce el colegio aunque se escriba con otra forma común', function (string $escrito) {
    expect(NombresCatalogo::colegioRepetido($escrito))->not->toBeNull();
})->with(['Colegio Hermano Miguel', 'U. Educativa Hermano Miguel', 'Unidad Educativa  "Hermano Miguel"', 'UE Hermano Miguel', 'Unidad Educativa Hno. Miguel']);

it('la ñ, las tildes y los dobles espacios no esconden un repetido', function () {
    Colegio::query()->create(['nombre' => 'Unidad Educativa Señor de los Ángeles']);

    expect(NombresCatalogo::colegioRepetido('senor  de los angeles'))->not->toBeNull()
        ->and(NombresCatalogo::colegioRepetido('SEÑOR DE LOS ÁNGELES'))->not->toBeNull();
});

it('un colegio mal creado con nombre de prenda (caso real "Falda Azul") no impide crear la prenda', function () {
    Colegio::query()->create(['nombre' => 'Falda Azul']);

    Livewire::actingAs($this->adminRm)->test(CreatePrenda::class)
        ->fillForm(['nombre' => 'Falda Azul', 'categoria' => 'ESCOLAR'])
        ->call('create')
        ->assertHasNoFormErrors();
});

it('un colegio escrito "U.E." recibe el mismo código que con "Unidad Educativa"', function () {
    expect(Colegio::codigoPara('U.E. La Salle'))->toBe(Colegio::codigoPara('Unidad Educativa La Salle'));
});

// Unir con… -------------------------------------------------------------------

it('al unir, el conjunto no se queda con el nombre del colegio borrado', function () {
    $bueno = Colegio::query()->create(['nombre' => 'Unidad Educativa Victoria Vásconez Cuvi']);
    $repetido = Colegio::query()->create(['nombre' => 'Victoria Vascones Cuvi']);
    $kit = Kit::query()->create(['colegio_id' => $repetido->id, 'nombre' => 'Interior Victoria Vascones Cuvi', 'responsable_id' => $this->rm->id]);

    app(UnirCatalogoService::class)->unirColegios($repetido, $bueno, $this->general);

    expect($kit->fresh()->codigo)->toBe('UEVVC-INTERIOR');
});

it('al unir tipos de prenda no quedan dos tarifas vigentes para la misma operación', function () {
    [$a, $b] = [Prenda::query()->create(['nombre' => 'Saco', 'categoria' => 'ESCOLAR']), Prenda::query()->create(['nombre' => 'Saco viejo', 'categoria' => 'ESCOLAR'])];
    foreach ([[$a, 2], [$b, 3]] as [$prenda, $valor]) {
        TarifaManoObra::query()->create(['prenda_id' => $prenda->id, 'operacion' => 'Costura', 'forma_pago' => 'POR_PRENDA', 'valor' => $valor, 'responsable_id' => $this->gl->id, 'vigente_desde' => '2026-11-01']);
    }

    try {
        app(UnirCatalogoService::class)->unirPrendas($b, $a, $this->general);
    } catch (InvalidArgumentException) {
        // Avisar del choque y no unir también es correcto.
    }

    expect(TarifaManoObra::query()->where('prenda_id', $a->id)->whereNull('vigente_hasta')->count())->toBe(1);
});

it('al unir no se pierden el contacto ni el teléfono del colegio repetido', function () {
    $repetido = Colegio::query()->create(['nombre' => 'Hermano Miguel 2', 'contacto' => 'Rectora', 'telefono' => '032800000']);

    app(UnirCatalogoService::class)->unirColegios($repetido, $this->colegio, $this->general);

    $quedo = $this->colegio->fresh();
    expect($quedo->telefono.' '.$quedo->notas)->toContain('032800000');
});

it('unir con un colegio desactivado no esconde de la venta los productos activos', function () {
    $inactivo = Colegio::query()->create(['nombre' => 'Unidad Educativa La Salle', 'activo' => false]);
    $this->sku($this->producto('Chompa', $this->rm), '34', 20);

    try {
        app(UnirCatalogoService::class)->unirColegios($this->colegio, $inactivo, $this->general);
    } catch (InvalidArgumentException) {
        // Negarse a unir también es correcto.
    }

    expect(app(CatalogoVentaService::class)->colegios())->toHaveCount(1);
});

// Encontrados por /code-review y comprobados aquí ------------------------------

it('un colegio que ya quedó repetido se puede editar (teléfono, desactivar)', function () {
    $repetido = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);

    Livewire::actingAs($this->adminRm)->test(EditColegio::class, ['record' => $repetido->getRouteKey()])
        ->fillForm(['telefono' => '032800000', 'activo' => false])
        ->call('save')
        ->assertHasNoFormErrors();
});

it('un tipo de prenda antiguo con el colegio en el nombre se puede editar', function () {
    $prenda = Prenda::query()->create(['nombre' => 'Saco del Hermano Miguel', 'categoria' => 'ESCOLAR']);

    Livewire::actingAs($this->adminRm)->test(EditPrenda::class, ['record' => $prenda->getRouteKey()])
        ->fillForm(['categoria' => 'DEPORTIVO'])
        ->call('save')
        ->assertHasNoFormErrors();
});

it('una tarifa que un administrador RM registra eligiendo GL no deja dos vigentes', function () {
    $prenda = Prenda::query()->create(['nombre' => 'Chompa', 'categoria' => 'DEPORTIVO']);
    $this->actingAs($this->adminRm);
    $datos = ['prenda_id' => $prenda->id, 'operacion' => 'Costura', 'forma_pago' => 'POR_PRENDA'];
    app(TarifaManoObraService::class)->registrar([...$datos, 'valor' => 1.5, 'responsable_id' => $this->rm->id], Carbon::parse('2026-11-01'));
    app(TarifaManoObraService::class)->registrar([...$datos, 'valor' => 1.8, 'responsable_id' => $this->gl->id], Carbon::parse('2026-12-01'));

    expect(TarifaManoObra::query()->withoutGlobalScopes()->where('responsable_id', $this->rm->id)->whereNull('vigente_hasta')->count())->toBe(1);
});

it('unir colegios detecta el mismo producto aunque uno diga Unisex y el otro no diga nada', function () {
    $repetido = Colegio::query()->create(['nombre' => 'Hermano Miguel 2']);
    $this->producto('Saco', $this->gl)->update(['genero' => 'UNISEX']);
    $this->producto('Saco', $this->gl, colegio: $repetido);

    expect(fn () => app(UnirCatalogoService::class)->unirColegios($repetido, $this->colegio, $this->general))
        ->toThrow(InvalidArgumentException::class);
});
