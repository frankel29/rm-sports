<?php

/*
 * Archivo: tests/Feature/Catalogo/UnirYRepetidosTest.php
 *
 * Tests de BUG-09 y BUG-10: no se crean colegios ni tipos de prenda
 * repetidos (parte A) y el administrador general une los que ya hay
 * (parte B) sin tocar ventas, inventario ni precios.
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\NombresCatalogo;
use App\Domain\Catalogo\Services\UnirCatalogoService;
use App\Domain\Costeo\Models\TarifaManoObra;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Enums\RolUsuario;
use App\Filament\Resources\Colegios\Pages\ListColegios;
use App\Filament\Resources\Modelos\Pages\CreateModelo;
use App\Filament\Resources\Prendas\Pages\CreatePrenda;
use App\Filament\Resources\Prendas\Pages\ListPrendas;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    $this->gl = Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'GL']);
    $this->general = User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => null]);
    $this->adminRm = User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => $this->rm->id]);
    $this->t40 = Talla::query()->create(['codigo' => '40', 'orden' => 40, 'tipo' => 'NUMERICA']);
    $this->saco = Prenda::query()->create(['nombre' => 'Saco', 'categoria' => 'ESCOLAR']);

    $this->producto = fn (Colegio $c, Prenda $p, ?string $color = null, string $genero = 'UNISEX') => Modelo::query()->create([
        'colegio_id' => $c->id, 'prenda_id' => $p->id, 'color' => $color, 'genero' => $genero,
        'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $this->gl->id,
    ]);
});

// Parte A -------------------------------------------------------------------

it('reconoce el mismo colegio escrito de varias formas', function () {
    Colegio::query()->create(['nombre' => 'Unidad Educativa Victoria Vásconez Cuvi']);

    foreach (['victoria vasconez cuvi', 'U.E. Victoria Vásconez Cuvi', 'UNIDAD EDUCATIVA  VICTORIA VASCONEZ CUVI'] as $escrito) {
        expect(NombresCatalogo::colegioRepetido($escrito))->not->toBeNull();
    }

    expect(NombresCatalogo::colegioRepetido('Vicente León'))->toBeNull();
});

it('no deja poner el colegio dentro del tipo de prenda', function () {
    Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);

    Livewire::actingAs($this->adminRm)->test(CreatePrenda::class)
        ->fillForm(['nombre' => 'Saco del Hermano Miguel', 'categoria' => 'ESCOLAR'])
        ->call('create')
        ->assertHasFormErrors(['nombre']);
});

it('acepta un tipo de prenda nuevo y normal', function () {
    Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);

    Livewire::actingAs($this->adminRm)->test(CreatePrenda::class)
        ->fillForm(['nombre' => 'Pantalón de tela', 'categoria' => 'ESCOLAR'])
        ->call('create')
        ->assertHasNoFormErrors();
});

it('reconoce un tipo de prenda escrito con guion bajo', function () {
    Prenda::query()->create(['nombre' => 'Chompa_deportiva', 'categoria' => 'DEPORTIVO']);

    expect(NombresCatalogo::prendaRepetida('Chompa deportiva'))->not->toBeNull();
});

it('el "+" de colegio en Productos tampoco deja crear uno repetido', function () {
    Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);

    Livewire::actingAs($this->general)->test(CreateModelo::class)
        ->callFormComponentAction('colegio_id', 'createOption', data: ['nombre' => 'Hermano Miguel'])
        ->assertHasFormComponentActionErrors(['nombre']);

    expect(Colegio::query()->count())->toBe(1);
});

it('avisa si el nombre de un colegio parece un tipo de prenda', function () {
    Prenda::query()->create(['nombre' => 'Falda Azul', 'categoria' => 'ESCOLAR']);

    expect(NombresCatalogo::pareceUnaPrenda('falda azul'))->toBeTrue()
        ->and(NombresCatalogo::pareceUnaPrenda('Unidad Educativa La Salle'))->toBeFalse();
});

// Parte B -------------------------------------------------------------------

it('une un colegio repetido: mueve productos y conjuntos, rearma códigos y conserva ventas e inventario', function () {
    $bueno = Colegio::query()->create(['nombre' => 'Unidad Educativa Victoria Vásconez Cuvi']);
    $repetido = Colegio::query()->forceCreate(['nombre' => 'Unidad Educativa Victoria Vásconez Cuvi 2', 'codigo' => 'UEVVC2']);
    $producto = ($this->producto)($repetido, $this->saco, 'Azul', 'MUJER');
    $sku = Sku::query()->create(['modelo_id' => $producto->id, 'talla_id' => $this->t40->id]);
    app(InventarioService::class)->registrar($sku, TipoMovimientoInventario::INVENTARIO_INICIAL, 4, Carbon::today(), $this->general);
    $kit = Kit::query()->create(['colegio_id' => $repetido->id, 'nombre' => 'Uniforme diario', 'responsable_id' => $this->gl->id]);

    $resultado = app(UnirCatalogoService::class)->unirColegios($repetido, $bueno, $this->general);

    expect($resultado)->toBe(['productos' => 1, 'conjuntos' => 1])
        ->and($producto->fresh()->colegio_id)->toBe($bueno->id)
        ->and($producto->fresh()->codigo)->toBe('UEVVC-SACO-AZUL-MUJER')
        ->and($sku->fresh()->codigo)->toBe('UEVVC-SACO-AZUL-MUJER-40')
        ->and($kit->fresh()->colegio_id)->toBe($bueno->id)
        ->and(app(InventarioService::class)->stock($sku->fresh()))->toBe(4.0)
        ->and(Colegio::query()->whereKey($repetido->id)->exists())->toBeFalse()
        ->and($bueno->fresh()->notas)->toContain('Se unió');
});

it('no une si quedarían dos productos iguales, y no cambia nada', function () {
    $bueno = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    $repetido = Colegio::query()->forceCreate(['nombre' => 'Hermano Miguel repetido', 'codigo' => 'UEHM2']);
    ($this->producto)($bueno, $this->saco, 'Celeste');
    $choca = ($this->producto)($repetido, $this->saco, 'celeste');

    expect(fn () => app(UnirCatalogoService::class)->unirColegios($repetido, $bueno, $this->general))
        ->toThrow(InvalidArgumentException::class, 'quedarían repetidos');

    expect($choca->fresh()->colegio_id)->toBe($repetido->id)
        ->and(Colegio::query()->count())->toBe(2);
});

it('une un tipo de prenda repetido con sus productos y tarifas', function () {
    $colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa Primero de Abril']);
    $repetida = Prenda::query()->forceCreate(['nombre' => 'Saco viejo', 'codigo' => 'SACO_PRIMERO_ABRIL', 'categoria' => 'ESCOLAR']);
    $producto = ($this->producto)($colegio, $repetida, 'Verde');
    TarifaManoObra::query()->create(['prenda_id' => $repetida->id, 'operacion' => 'Costura', 'forma_pago' => 'POR_PRENDA', 'valor' => 2, 'responsable_id' => $this->gl->id, 'vigente_desde' => '2026-11-01']);

    $resultado = app(UnirCatalogoService::class)->unirPrendas($repetida, $this->saco, $this->general);

    expect($resultado)->toBe(['productos' => 1, 'tarifas' => 1])
        ->and($producto->fresh()->prenda_id)->toBe($this->saco->id)
        ->and($producto->fresh()->codigo)->toBe('UEPA-SACO-VERDE')
        ->and(Prenda::query()->whereKey($repetida->id)->exists())->toBeFalse();
});

it('solo el administrador general puede unir', function () {
    $a = Colegio::query()->create(['nombre' => 'Unidad Educativa Uno']);
    $b = Colegio::query()->create(['nombre' => 'Unidad Educativa Dos']);

    expect(fn () => app(UnirCatalogoService::class)->unirColegios($a, $b, $this->adminRm))
        ->toThrow(InvalidArgumentException::class, 'administrador general');

    Livewire::actingAs($this->adminRm)->test(ListColegios::class)->assertTableActionHidden('unir', $a);
    Livewire::actingAs($this->general)->test(ListColegios::class)->assertTableActionVisible('unir', $a);
    Livewire::actingAs($this->adminRm)->test(ListPrendas::class)->assertTableActionHidden('unir', $this->saco);
});

it('desde la lista de colegios el administrador general une con un toque', function () {
    $bueno = Colegio::query()->create(['nombre' => 'Unidad Educativa Ramón Barba Naranjo']);
    $repetido = Colegio::query()->forceCreate(['nombre' => 'Ramon Barba Naranjo (repetido)', 'codigo' => 'UERBN2']);
    $producto = ($this->producto)($repetido, $this->saco, 'Azul');

    Livewire::actingAs($this->general)->test(ListColegios::class)
        ->callTableAction('unir', $repetido, data: ['se_queda_id' => $bueno->id])
        ->assertNotified('Unido con Unidad Educativa Ramón Barba Naranjo');

    expect($producto->fresh()->colegio_id)->toBe($bueno->id);
});
