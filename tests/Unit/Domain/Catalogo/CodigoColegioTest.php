<?php

/*
 * Archivo: tests/Unit/Domain/Catalogo/CodigoColegioTest.php
 *
 * Tests del código de colegio (UE + iniciales, sin repetir) y su vista previa
 * en el formulario.
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Enums\RolUsuario;
use App\Filament\Resources\Colegios\Pages\CreateColegio;
use App\Models\User;

it('arma el código del colegio con UE y hasta 3 iniciales en mayúscula', function (string $nombre, string $codigo) {
    expect(Colegio::codigoPara($nombre))->toBe($codigo);
})->with([
    ['Unidad Educativa Hermano Miguel', 'UEHM'],
    ['Victoria Vascones Cuvi', 'UEVVC'],
    ['Unidad Educativa Victoria Vásconez Cuvi', 'UEVVC'],
    ['Unidad Educativa Juan Abel Echeverría Ramírez', 'UEJAE'],
    ['Unidad Educativa Vicente León', 'UEVL'],
    ['unidad educativa vicente de la cruz', 'UEVC'],
]);

it('no repite códigos: el segundo colegio con las mismas iniciales lleva un número', function () {
    $primero = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    $segundo = Colegio::query()->create(['nombre' => 'Unidad Educativa Hernán Malo']);

    expect($primero->codigo)->toBe('UEHM')
        ->and($segundo->codigo)->toBe('UEHM2');
});

it('el formulario muestra el código mientras se escribe el nombre e ignora uno escrito a mano', function () {
    $this->actingAs(User::factory()->conRol(RolUsuario::ADMIN)->create());

    Livewire\Livewire::test(CreateColegio::class)
        ->fillForm(['nombre' => 'Unidad Educativa Victoria Vásconez Cuvi'])
        ->assertSchemaStateSet(['codigo' => 'UEVVC'])
        ->fillForm(['codigo' => 'XX'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Colegio::query()->sole()->codigo)->toBe('UEVVC');
});
