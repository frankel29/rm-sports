<?php

/*
 * Archivo: tests/Feature/Catalogo/OrdenarCodigosTest.php
 *
 * Tests del estándar de códigos y del comando codigos:ordenar (incluida la
 * simulación).
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    $colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    $prenda = Prenda::query()->create(['nombre' => 'Saco de lana', 'categoria' => 'ESCOLAR']);
    $this->modelo = Modelo::query()->create(['colegio_id' => $colegio->id, 'prenda_id' => $prenda->id, 'tipo_abastecimiento' => 'COMPRADO', 'responsable_id' => $rm->id]);
    $this->sku = Sku::query()->create(['modelo_id' => $this->modelo->id, 'talla_id' => Talla::query()->create(['codigo' => '4-6', 'orden' => 4, 'tipo' => 'NUMERICA'])->id]);
    $this->kit = Kit::query()->create(['colegio_id' => $colegio->id, 'nombre' => 'Interior', 'responsable_id' => $rm->id]);
});

it('los códigos nuevos siguen el estándar COLEGIO-PRENDA-TALLA', function () {
    expect($this->modelo->codigo)->toBe('UEHM-SACO_LANA')
        ->and($this->sku->codigo)->toBe('UEHM-SACO_LANA-4_6')
        ->and($this->kit->codigo)->toBe('UEHM-INTERIOR');
});

it('ordena los códigos antiguos sin perder las relaciones', function () {
    DB::table('colegios')->update(['codigo' => 'UE_HM']);
    DB::table('modelos')->update(['codigo' => 'HM-SACO-DE-LANA']);
    DB::table('skus')->update(['codigo' => 'HM-SACO-DE-LANA-4-6']);

    $this->artisan('codigos:ordenar')->assertSuccessful();

    expect(Colegio::query()->sole()->codigo)->toBe('UEHM')
        ->and($this->modelo->fresh()->codigo)->toBe('UEHM-SACO_LANA')
        ->and($this->sku->fresh()->codigo)->toBe('UEHM-SACO_LANA-4_6')
        ->and($this->sku->fresh()->modelo_id)->toBe($this->modelo->id);
});

it('la simulación no guarda nada', function () {
    DB::table('colegios')->update(['codigo' => 'UE_HM']);

    $this->artisan('codigos:ordenar --simular')->assertSuccessful();

    expect(Colegio::query()->sole()->codigo)->toBe('UE_HM');
});
