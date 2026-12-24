<?php

/*
 * Archivo: tests/Feature/Filament/TallasPaginaTest.php
 *
 * Test de la tabla de tallas: muestra en qué tipos de prenda se usa cada talla.
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Enums\RolUsuario;
use App\Filament\Resources\Tallas\Pages\ListTallas;
use App\Models\User;
use Livewire\Livewire;

it('cada talla muestra en qué tipos de prenda se usa', function () {
    $rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    $colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    $producto = fn (string $prenda) => Modelo::query()->create([
        'colegio_id' => $colegio->id,
        'prenda_id' => Prenda::query()->create(['nombre' => $prenda, 'categoria' => 'DEPORTIVO'])->id,
        'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $rm->id,
    ]);
    $exterior = $producto('Exterior');
    $saco = $producto('Saco de lana');

    $cuarenta = Talla::query()->create(['codigo' => '40', 'orden' => 40, 'tipo' => 'NUMERICA']);
    $cuarentaYDos = Talla::query()->create(['codigo' => '42', 'orden' => 42, 'tipo' => 'NUMERICA']);
    $sinUso = Talla::query()->create(['codigo' => '99', 'orden' => 99, 'tipo' => 'NUMERICA']);
    Sku::query()->create(['modelo_id' => $exterior->id, 'talla_id' => $cuarenta->id]);
    Sku::query()->create(['modelo_id' => $saco->id, 'talla_id' => $cuarenta->id]);
    Sku::query()->create(['modelo_id' => $exterior->id, 'talla_id' => $cuarentaYDos->id]);

    $this->actingAs(User::factory()->conRol(RolUsuario::ADMIN)->create());

    Livewire::test(ListTallas::class)
        ->assertTableColumnStateSet('se_usa_en', ['Exterior', 'Saco de lana'], $cuarenta)
        ->assertTableColumnStateSet('se_usa_en', ['Exterior'], $cuarentaYDos)
        ->assertTableColumnStateSet('se_usa_en', null, $sinUso);
});
