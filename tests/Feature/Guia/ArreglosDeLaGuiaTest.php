<?php

/*
 * Archivo: tests/Feature/Guia/ArreglosDeLaGuiaTest.php
 *
 * Tests de lo que encontró la sesión que armó la guía para la familia
 * (2026-12-23): las medias del Interior se ven con la cuenta RM, los nombres
 * con guion bajo se muestran con espacio, sin códigos a la vista, corregir
 * los precios del día de una sola vez y el orden del Interior en la venta.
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
use App\Filament\Resources\Kits\Pages\EditKit;
use App\Filament\Resources\Kits\RelationManagers\PreciosEnConjuntoRelationManager;
use App\Filament\Resources\Modelos\Pages\ListModelos;
use App\Filament\Resources\Skus\SkuResource;
use App\Filament\Vender\Pages\Vender;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    $this->gl = Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'GL']);
    $this->general = User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => null]);
    $this->adminRm = User::factory()->conRol(RolUsuario::VENDEDOR, RolUsuario::ADMIN)->create(['responsable_id' => $this->rm->id]);
    $this->colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa La Salle']);
    $this->producto = fn (string $prenda, Responsable $linea) => Modelo::query()->create([
        'colegio_id' => $this->colegio->id,
        'prenda_id' => Prenda::query()->create(['nombre' => $prenda, 'categoria' => 'DEPORTIVO'])->id,
        'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $linea->id,
    ]);
    $this->talla = fn (string $codigo) => Talla::query()->firstOrCreate(['codigo' => $codigo], ['orden' => (int) $codigo ?: 4, 'tipo' => 'NUMERICA']);
});

it('la cuenta RM ve el nombre y la línea de las medias GL dentro del Interior', function () {
    $interior = Kit::query()->create(['colegio_id' => $this->colegio->id, 'nombre' => 'Interior', 'responsable_id' => $this->rm->id]);
    $interior->componentes()->create(['modelo_id' => ($this->producto)('Camiseta deportiva', $this->rm)->id, 'cantidad' => 1]);
    $interior->componentes()->create(['modelo_id' => ($this->producto)('Medias', $this->gl)->id, 'cantidad' => 1]);

    Livewire::actingAs($this->adminRm)
        ->test(PreciosEnConjuntoRelationManager::class, ['ownerRecord' => $interior, 'pageClass' => EditKit::class])
        ->assertSee('Medias')
        ->assertSee('GL');
});

it('un tipo de prenda o un conjunto con guion bajo se muestra con espacio', function () {
    $prenda = Prenda::query()->create(['nombre' => 'Pantaloneta_deportiva', 'categoria' => 'DEPORTIVO']);
    $kit = Kit::query()->create(['colegio_id' => $this->colegio->id, 'nombre' => 'Interior_salle', 'responsable_id' => $this->rm->id]);

    expect($prenda->fresh()->nombre)->toBe('Pantaloneta deportiva')
        ->and($kit->fresh()->nombre)->toBe('Interior salle')
        ->and($prenda->fresh()->codigo)->toBe('PANTALONETA_DEPORTIVA');
});

it('el aviso de precio repetido y el historial de una talla no muestran códigos', function () {
    $sku = Sku::query()->create(['modelo_id' => ($this->producto)('Camiseta deportiva', $this->rm)->id, 'talla_id' => ($this->talla)('30')->id]);
    app(PrecioVentaService::class)->registrar($sku, 6, true, Carbon::tomorrow(), $this->rm);

    expect(fn () => app(PrecioVentaService::class)->registrar($sku, 7, true, Carbon::today(), $this->rm))
        ->toThrow(InvalidArgumentException::class, 'Camiseta deportiva talla 30');

    expect(SkuResource::getRecordTitle($sku))->toBe('Camiseta deportiva Unidad Educativa La Salle talla 30');
});

it('el inventario inicial repetido se nombra sin código', function () {
    $sku = Sku::query()->create(['modelo_id' => ($this->producto)('Camiseta deportiva', $this->rm)->id, 'talla_id' => ($this->talla)('30')->id]);
    app(InventarioService::class)->registrar($sku, TipoMovimientoInventario::INVENTARIO_INICIAL, 5, Carbon::today(), $this->general);

    expect(fn () => app(InventarioService::class)->registrar($sku, TipoMovimientoInventario::INVENTARIO_INICIAL, 5, Carbon::today(), $this->general))
        ->toThrow(InvalidArgumentException::class, 'Camiseta deportiva talla 30 ya tiene inventario inicial');
});

it('con el botón Precios se corrigen de una vez los precios puestos hoy, y el de antes no se toca', function () {
    $camiseta = ($this->producto)('Camiseta deportiva', $this->rm);
    $skus = collect(['28', '30', '32'])->map(fn ($t) => Sku::query()->create(['modelo_id' => $camiseta->id, 'talla_id' => ($this->talla)($t)->id]));
    $this->travel(-5)->days();
    $viejo = app(PrecioVentaService::class)->registrar($skus[0], 5, true, Carbon::today(), $this->rm);
    $this->travelBack();

    $poner = function (string $precio) use ($camiseta) {
        $pagina = Livewire::actingAs($this->adminRm)->test(ListModelos::class)->mountTableAction('precios', $camiseta);
        foreach (array_keys($pagina->get('mountedActions.0.data.filas')) as $fila) {
            $pagina->set("mountedActions.0.data.filas.{$fila}.nuevo", $precio);
        }
        $pagina->set('mountedActions.0.data.responsable_id', $this->rm->id)->callMountedTableAction()->assertHasNoTableActionErrors();
    };

    $poner('65');   // error de tipeo en las 3 tallas
    $poner('6.50'); // se corrige con la misma acción

    foreach ($skus as $sku) {
        expect(app(PrecioVentaService::class)->vigente($sku)->precio)->toBe('6.50')
            ->and(PrecioVenta::query()->where('vendible_id', $sku->id)->whereNull('vigente_hasta')->count())->toBe(1);
    }

    expect($viejo->fresh())->not->toBeNull()
        ->and($viejo->fresh()->vigente_hasta?->toDateString())->toBe(today()->subDay()->toDateString());
});

it('en el Interior la venta numera los pasos: primero las medias, después la talla del conjunto', function () {
    $camiseta = ($this->producto)('Camiseta deportiva', $this->rm);
    $medias = ($this->producto)('Medias', $this->gl);
    $t30 = ($this->talla)('30');
    $t4 = Talla::query()->create(['codigo' => '4-6', 'orden' => 4, 'tipo' => 'NUMERICA']);
    foreach ([[$camiseta, $t30, 6], [$medias, $t4, 2]] as [$m, $t, $p]) {
        $sku = Sku::query()->create(['modelo_id' => $m->id, 'talla_id' => $t->id]);
        app(PrecioVentaService::class)->registrar($sku, $p, true, Carbon::today(), $m->responsable);
    }
    $interior = Kit::query()->create(['colegio_id' => $this->colegio->id, 'nombre' => 'Interior', 'responsable_id' => $this->rm->id]);
    $interior->componentes()->create(['modelo_id' => $camiseta->id, 'cantidad' => 1]);
    $interior->componentes()->create(['modelo_id' => $medias->id, 'cantidad' => 1]);

    Livewire::actingAs($this->adminRm)->test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'k'.$interior->id)
        ->assertSeeInOrder(['1. Elige la talla de medias', '2. Elige la talla de interior']);
});
