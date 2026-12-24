<?php

/*
 * Archivo: tests/Feature/Filament/ConjuntosPaginaTest.php
 *
 * Tests de la pantalla Conjuntos: ambos tipos juntos, crear en una funda,
 * visibilidad por línea (RM ve piezas GL; GL ve sin editar), filtros, y que el
 * exterior también aparece en Productos, marcado como conjunto.
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\ModeloParte;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Enums\RolUsuario;
use App\Filament\Pages\Conjuntos;
use App\Filament\Resources\Kits\KitResource;
use App\Filament\Resources\Modelos\ModeloResource;
use App\Filament\Resources\Modelos\Pages\EditModelo;
use App\Filament\Resources\Modelos\Pages\ListModelos;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    $this->colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    $producto = fn (string $nombre) => Modelo::query()->create([
        'colegio_id' => $this->colegio->id,
        'prenda_id' => Prenda::query()->create(['nombre' => $nombre, 'categoria' => 'DEPORTIVO'])->id,
        'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $this->rm->id,
    ]);

    $this->exterior = $producto('Exterior');
    $this->chompa = $producto('Chompa');
    $this->pantalon = $producto('Pantalón');
    $this->camiseta = $producto('Camiseta');

    $interior = Kit::query()->create(['colegio_id' => $this->colegio->id, 'nombre' => 'Interior', 'responsable_id' => $this->rm->id]);
    $interior->componentes()->create(['modelo_id' => $this->camiseta->id, 'cantidad' => 1]);

    $this->actingAs(User::factory()->conRol(RolUsuario::ADMIN)->create());
});

it('muestra los dos tipos de conjunto juntos, por colegio', function () {
    $this->exterior->partes()->createMany([['parte_modelo_id' => $this->chompa->id], ['parte_modelo_id' => $this->pantalon->id]]);

    $this->get('/admin/conjuntos')
        ->assertSuccessful()
        ->assertSeeInOrder(['Unidad Educativa Hermano Miguel', 'Exterior', 'en una funda', 'chompa + pantalón'])
        ->assertSee('Interior')
        ->assertSee('en fundas separadas');
});

it('crea un conjunto en una funda eligiendo el producto y sus piezas', function () {
    Livewire::test(Conjuntos::class)
        ->callAction('nuevo', data: [
            'como' => 'una',
            'colegio_id' => $this->colegio->id,
            'modelo_id' => $this->exterior->id,
            'partes' => [$this->chompa->id, $this->pantalon->id],
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Conjunto guardado');

    expect(ModeloParte::query()->where('modelo_id', $this->exterior->id)->pluck('parte_modelo_id')->sort()->values()->all())
        ->toBe([$this->chompa->id, $this->pantalon->id]);
});

it('un conjunto en una funda necesita al menos dos piezas', function () {
    Livewire::test(Conjuntos::class)
        ->callAction('nuevo', data: [
            'como' => 'una',
            'colegio_id' => $this->colegio->id,
            'modelo_id' => $this->exterior->id,
            'partes' => [$this->chompa->id],
        ])
        ->assertHasActionErrors(['partes']);

    expect(ModeloParte::query()->count())->toBe(0);
});

it('en fundas separadas lleva al formulario de conjunto de siempre', function () {
    Livewire::test(Conjuntos::class)
        ->callAction('nuevo', data: ['como' => 'separadas'])
        ->assertRedirect(KitResource::getUrl('create'));
});

it('la lista antigua de conjuntos lleva a la pantalla nueva', function () {
    $this->get('/admin/conjuntos/en-fundas-separadas')->assertRedirect('/admin/conjuntos');
});

it('un conjunto en una funda aparece en Productos marcado como conjunto (BUG-01)', function () {
    $this->exterior->partes()->createMany([['parte_modelo_id' => $this->chompa->id], ['parte_modelo_id' => $this->pantalon->id]]);

    Livewire::test(ListModelos::class)
        ->assertCanSeeTableRecords([$this->exterior, $this->chompa, $this->pantalon, $this->camiseta])
        ->assertSee('Conjunto en una funda');
});

it('al abrir el exterior se pueden poner sus precios y el camino de vuelta es Conjuntos', function () {
    $this->exterior->partes()->createMany([['parte_modelo_id' => $this->chompa->id], ['parte_modelo_id' => $this->pantalon->id]]);

    $this->get(ModeloResource::getUrl('edit', ['record' => $this->exterior]))
        ->assertSuccessful()
        ->assertSee('Precios')
        ->assertSee('Conteo inicial')
        ->assertSee(Conjuntos::getUrl());
});

it('el botón Precios del exterior abre con sus tallas', function () {
    $talla = Talla::query()->create(['codigo' => '34', 'orden' => 34, 'tipo' => 'NUMERICA']);
    Sku::query()->create(['modelo_id' => $this->exterior->id, 'talla_id' => $talla->id]);

    Livewire::test(EditModelo::class, ['record' => $this->exterior->getRouteKey()])
        ->mountAction('precios')
        ->assertActionMounted('precios');
});

describe('conjuntos que mezclan líneas', function () {
    beforeEach(function () {
        // El interior es de RM pero trae las medias de GL.
        $this->gl = Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'GL']);
        $this->medias = Modelo::query()->create([
            'colegio_id' => $this->colegio->id,
            'prenda_id' => Prenda::query()->create(['nombre' => 'Medias', 'categoria' => 'DEPORTIVO'])->id,
            'tipo_abastecimiento' => 'COMPRADO', 'responsable_id' => $this->gl->id,
        ]);
        $this->interior = Kit::query()->where('nombre', 'Interior')->sole();
        $this->interior->componentes()->create(['modelo_id' => $this->medias->id, 'cantidad' => 1]);
    });

    it('el administrador de RM ve todas las piezas, también las de GL', function () {
        $this->actingAs(User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => $this->rm->id]));

        $this->get('/admin/conjuntos')
            ->assertSuccessful()
            ->assertSee('camiseta + medias')
            ->assertSee(KitResource::getUrl('edit', ['record' => $this->interior]));

        $this->get(KitResource::getUrl('edit', ['record' => $this->interior]))->assertSuccessful();
    });

    it('el administrador de GL ve el conjunto donde van sus piezas, sin poder editarlo', function () {
        $this->actingAs(User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => $this->gl->id]));

        $this->get('/admin/conjuntos')
            ->assertSuccessful()
            ->assertSee('Interior')
            ->assertSee('camiseta + medias')
            ->assertSee('lo administra RM')
            ->assertDontSee(KitResource::getUrl('edit', ['record' => $this->interior]));
    });

    it('el administrador de GL no ve conjuntos de RM sin piezas suyas', function () {
        $this->exterior->partes()->createMany([['parte_modelo_id' => $this->chompa->id], ['parte_modelo_id' => $this->pantalon->id]]);
        $this->actingAs(User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => $this->gl->id]));

        $this->get('/admin/conjuntos')->assertDontSee('chompa + pantalón');
    });
});

it('filtra por colegio', function () {
    $otro = Colegio::query()->create(['nombre' => 'Unidad Educativa Vicente León']);
    Kit::query()->create(['colegio_id' => $otro->id, 'nombre' => 'Terno jean', 'responsable_id' => $this->rm->id]);

    Livewire::test(Conjuntos::class)
        ->assertSee('Terno jean')
        ->assertSee('Interior')
        ->call('elegirColegio', $otro->id)
        ->assertSee('Terno jean')
        ->assertDontSee('camiseta')
        ->call('elegirColegio', null)
        ->assertSee('camiseta');
});

it('Productos se filtra por colegio', function () {
    $otro = Colegio::query()->create(['nombre' => 'Unidad Educativa Vicente León']);
    $sacoOtro = Modelo::query()->create([
        'colegio_id' => $otro->id,
        'prenda_id' => Prenda::query()->create(['nombre' => 'Saco de lana', 'categoria' => 'DEPORTIVO'])->id,
        'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $this->rm->id,
    ]);

    Livewire::test(ListModelos::class)
        ->assertCanSeeTableRecords([$this->camiseta, $sacoOtro])
        ->filterTable('colegio_id', $otro->id)
        ->assertCanSeeTableRecords([$sacoOtro])
        ->assertCanNotSeeTableRecords([$this->camiseta]);
});
