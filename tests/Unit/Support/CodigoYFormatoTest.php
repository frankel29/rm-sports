<?php

/*
 * Archivo: tests/Unit/Support/CodigoYFormatoTest.php
 *
 * Tests de Codigo (segmentos y unión) y Formato (dinero, cantidades, leer
 * números con coma o punto).
 */

use App\Support\Codigo;
use App\Support\Formato;

it('arma un nivel del código en mayúsculas, sin tildes y sin palabras menores', function (string $texto, string $esperado) {
    expect(Codigo::segmento($texto))->toBe($esperado);
})->with([
    ['Chompa', 'CHOMPA'],
    ['Pantalón de lana', 'PANTALON_LANA'],
    ['  saco   de  la  lana ', 'SACO_LANA'],
    ['Camiseta polo/manga corta', 'CAMISETA_POLO_MANGA_CORTA'],
    ['4-6', '4_6'],
    ['De', 'DE'], // si todo son palabras menores, se conservan
]);

it('une los niveles con guion y salta los vacíos', function () {
    expect(Codigo::unir('UEHM', 'CAMISA', '', null, 'MUJER'))->toBe('UEHM-CAMISA-MUJER');
});

it('muestra dinero y cantidades como los escribe la familia', function () {
    expect(Formato::dinero('1234.5'))->toBe('1.234,50')
        ->and(Formato::dinero(null))->toBe('0,00')
        ->and(Formato::cantidad(3.0))->toBe('3')
        ->and(Formato::cantidad(2.5))->toBe('2,5')
        ->and(Formato::cantidad(-1))->toBe('-1');
});

it('lee números escritos con coma o punto', function (mixed $valor, ?string $esperado) {
    expect(Formato::leerNumero($valor))->toBe($esperado);
})->with([
    ['12,50', '12.50'],
    ['12.50', '12.50'],
    ['1.234,50', '1234.50'],
    [' 7 ', '7'],
    ['doce', null],
    ['', null],
]);
