<?php

/*
 * Archivo: tests/Feature/Filament/PreciosConjuntoTest.php
 *
 * Tests de las pestañas de precios del conjunto (por talla y pieza dentro del
 * conjunto).
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Enums\RolUsuario;
use App\Filament\RelationManagers\PreciosVentaRelationManager;
use App\Filament\Resources\Kits\Pages\EditKit;
use App\Filament\Resources\Kits\RelationManagers\PreciosEnConjuntoRelationManager;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->conRol(RolUsuario::ADMIN)->create();
    $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    $this->gl = Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'GL']);
    $this->t36 = Talla::query()->create(['codigo' => '36', 'orden' => 36, 'tipo' => 'NUMERICA']);

    $colegio = Colegio::query()->create(['codigo' => 'COL', 'nombre' => 'Colegio']);
    $crear = fn (string $codigo, Responsable $r) => Modelo::query()->create([
        'codigo' => $codigo,
        'colegio_id' => $colegio->id,
        'prenda_id' => Prenda::query()->create(['codigo' => $codigo, 'nombre' => $codigo, 'categoria' => 'DEPORTIVO'])->id,
        'tipo_abastecimiento' => 'FABRICADO',
        'responsable_id' => $r->id,
    ]);

    $this->kit = Kit::query()->create(['codigo' => 'COL-INTERIOR', 'nombre' => 'Interior', 'responsable_id' => $this->rm->id]);
    $this->kit->componentes()->create(['modelo_id' => $crear('COL-CAMISETA', $this->rm)->id, 'cantidad' => 1]);
    $this->medias = $this->kit->componentes()->create(['modelo_id' => $crear('COL-MEDIAS', $this->gl)->id, 'cantidad' => 1]);
});

it('la edición del conjunto muestra sus pestañas de precios', function () {
    $this->actingAs($this->admin)
        ->get("/admin/conjuntos/en-fundas-separadas/{$this->kit->id}/edit")
        ->assertSuccessful()
        ->assertSee('Precios de venta')
        ->assertSee('Precio de cada pieza dentro del conjunto');
});

it('registra el precio del conjunto para una talla', function () {
    Livewire::actingAs($this->admin)
        ->test(PreciosVentaRelationManager::class, ['ownerRecord' => $this->kit, 'pageClass' => EditKit::class])
        ->callTableAction('registrarPrecio', data: [
            'talla_id' => $this->t36->id,
            'precio' => 13.5,
            'incluye_iva' => true,
            'vigente_desde' => now()->toDateString(),
            'responsable_id' => $this->rm->id,
        ])
        ->assertHasNoTableActionErrors();

    expect(app(PrecioVentaService::class)->vigente($this->kit, talla: $this->t36)->precio)->toBe('13.50')
        ->and(app(PrecioVentaService::class)->vigente($this->kit))->toBeNull();
});

it('fija el precio de una pieza dentro del conjunto', function () {
    Livewire::actingAs($this->admin)
        ->test(PreciosEnConjuntoRelationManager::class, ['ownerRecord' => $this->kit, 'pageClass' => EditKit::class])
        ->callTableAction('fijarPrecio', $this->medias, data: [
            'precio' => 1.5,
            'incluye_iva' => true,
            'vigente_desde' => now()->toDateString(),
        ])
        ->assertHasNoTableActionErrors()
        ->assertSee('1,50');

    expect(app(PrecioVentaService::class)->vigente($this->medias)->precio)->toBe('1.50');
});
