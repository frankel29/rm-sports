<?php

/*
 * Archivo: tests/Feature/Importacion/ImportarHojaDePreciosTest.php
 *
 * Tests de la importación de la hoja de precios (fuera del menú, código
 * conservado).
 */

use App\Domain\Catalogo\Enums\TipoAbastecimiento;
use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Importacion\ImportarPlantillaService;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Ventas\Services\CajaService;
use App\Domain\Ventas\Services\VentaService;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Arma una hoja de precios como la que llena la familia.
 *
 * @param  array<int, array<int, mixed>>  $filasColegio  Línea | Producto | Talla | Precio | Cantidad | Notas
 * @param  array<int, array<int, mixed>>  $filasPaquetes  Sigla | Paquete | Lleva | Parte fija | Notas
 */
function crearHojaDePrecios(array $filasColegio, array $filasPaquetes, string $sigla = 'HM', ?string $fechaConteo = '15/10/2026', string $hojaConjuntos = 'Paquetes'): string
{
    $libro = new Spreadsheet;
    $libro->getActiveSheet()->setTitle('Instrucciones');

    $colegio = $libro->createSheet();
    $colegio->setTitle('Hermano Miguel');
    $colegio->fromArray([
        ['Colegio', 'Unidad Educativa Hermano Miguel'],
        ['Sigla', $sigla],
        ['Fecha del conteo', $fechaConteo],
        [],
        ['Línea', 'Producto', 'Talla', 'Precio', 'Cantidad que hay', 'Notas'],
    ]);
    $colegio->fromArray($filasColegio, null, 'A6');

    $paquetes = $libro->createSheet();
    $paquetes->setTitle($hojaConjuntos);
    $paquetes->fromArray(['Colegio (sigla)', 'Paquete', 'Lleva', 'Parte fija de la otra línea', 'Notas']);
    $paquetes->fromArray($filasPaquetes, null, 'A2');

    $ruta = storage_path('app/test-hoja-precios-'.uniqid().'.xlsx');
    (new Xlsx($libro))->save($ruta);

    return $ruta;
}

function filasHermanoMiguel(): array
{
    return [
        ['RM', 'Exterior', '34', 18, 5, 'Chompa + pantalón'],
        [null, null, '36', 19, 3, null],
        [],
        ['RM', 'Interior', '34', 13.5, null, 'Paquete'],
        [null, null, '36', 13.5, null, null],
        [],
        ['RM', 'Camiseta', '34', 7, 10, null],
        [null, null, '36', 7, 8, null],
        ['RM', 'Pantaloneta', '34', 6, 9, null],
        [null, null, '36', 6, 7, null],
        ['GL', 'Medias', '8-10', 2, 30, null],
        ['GL', 'Saco de lana', '40', 25, 2, null],
        [null, null, '45', 27, 1, null],
    ];
}

function paquetesHermanoMiguel(): array
{
    return [
        ['HM', 'Interior', 'Camiseta', null, null],
        [null, null, 'Pantaloneta', null, null],
        [null, null, 'Medias', 1.5, 'Lo que recibe GL'],
    ];
}

beforeEach(function () {
    $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    $this->gl = Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'GL']);
    $this->user = User::factory()->create();
    $this->servicio = app(ImportarPlantillaService::class);
    $this->sku = fn (string $modelo, string $talla) => Sku::query()
        ->whereHas('modelo', fn ($q) => $q->where('codigo', $modelo))
        ->whereHas('talla', fn ($q) => $q->where('codigo', $talla))
        ->firstOrFail();
});

it('carga colegio, productos con sus códigos, precios e inventario sin que la familia escriba códigos', function () {
    $resultados = $this->servicio->confirmarTodo(crearHojaDePrecios(filasHermanoMiguel(), paquetesHermanoMiguel()), $this->user);

    foreach ($resultados as $hoja => $resultado) {
        expect($resultado->filasConError)->toBe(0, "{$hoja}: ".json_encode($resultado->errores));
    }

    $exterior = Modelo::query()->where('codigo', 'UEHM-EXTERIOR')->firstOrFail();
    $medias = Modelo::query()->where('codigo', 'UEHM-MEDIAS')->firstOrFail();

    expect(Colegio::query()->where('codigo', 'UEHM')->value('nombre'))->toBe('Unidad Educativa Hermano Miguel')
        ->and($exterior->responsable_id)->toBe($this->rm->id)
        ->and($exterior->tipo_abastecimiento)->toBe(TipoAbastecimiento::FABRICADO)
        ->and($medias->responsable_id)->toBe($this->gl->id)
        ->and($medias->tipo_abastecimiento)->toBe(TipoAbastecimiento::COMPRADO)
        ->and(app(PrecioVentaService::class)->vigente(($this->sku)('UEHM-EXTERIOR', '34'))->precio)->toBe('18.00')
        ->and(app(InventarioService::class)->stock(($this->sku)('UEHM-EXTERIOR', '34')))->toBe(5.0)
        ->and(Modelo::query()->where('codigo', 'UEHM-INTERIOR')->exists())->toBeFalse();

    // Solo las tallas escritas: el saco 40–45 no recibe las tallas 42 o 44 de los uniformes.
    expect(Sku::query()->whereHas('modelo', fn ($q) => $q->where('codigo', 'UEHM-SACO_LANA'))->count())->toBe(2)
        ->and(Talla::query()->where('codigo', '8-10')->value('orden'))->toBe(8);
});

it('arma el interior como paquete con su precio por talla y la parte fija de GL, y la venta reparte bien', function () {
    $this->servicio->confirmarTodo(crearHojaDePrecios(filasHermanoMiguel(), paquetesHermanoMiguel()), $this->user);

    $interior = Kit::query()->where('codigo', 'UEHM-INTERIOR')->firstOrFail();
    $t36 = Talla::query()->where('codigo', '36')->firstOrFail();

    expect($interior->responsable_id)->toBe($this->rm->id)
        ->and($interior->componentes()->count())->toBe(3)
        ->and(app(PrecioVentaService::class)->vigente($interior, talla: $t36)->precio)->toBe('13.50');

    app(CajaService::class)->abrir($this->user);
    $venta = app(VentaService::class)->confirmar([[
        'kit_id' => $interior->id,
        'talla_id' => $t36->id,
        'tallas' => [Modelo::query()->where('codigo', 'UEHM-MEDIAS')->value('id') => Talla::query()->where('codigo', '8-10')->value('id')],
    ]], $this->user);

    expect($venta->total)->toBe('13.50')
        ->and(app(VentaService::class)->totalesPorResponsable($venta))->toBe([
            $this->rm->id => '12.00',
            $this->gl->id => '1.50',
        ]);
});

it('no deja contar un paquete y no guarda nada si hay errores', function () {
    $filas = filasHermanoMiguel();
    $filas[3][4] = 4; // cantidad en el interior

    $resultados = $this->servicio->confirmarTodo(crearHojaDePrecios($filas, paquetesHermanoMiguel()), $this->user);

    expect($resultados['Hermano Miguel']->errores)->toHaveKey(9)
        ->and($resultados['Hermano Miguel']->errores[9])->toContain('no se cuenta')
        ->and(Modelo::query()->count())->toBe(0);
});

it('volver a cargar la misma hoja (sin cantidades) no duplica precios', function () {
    $sinCantidades = array_map(fn ($f) => $f === [] ? [] : [$f[0], $f[1], $f[2], $f[3], null, $f[5]], filasHermanoMiguel());
    $ruta = crearHojaDePrecios($sinCantidades, paquetesHermanoMiguel());

    $this->servicio->confirmarTodo($ruta, $this->user);
    $segunda = $this->servicio->confirmarTodo($ruta, $this->user);

    foreach ($segunda as $hoja => $resultado) {
        expect($resultado->filasConError)->toBe(0, "{$hoja}: ".json_encode($resultado->errores));
    }

    expect(($this->sku)('UEHM-EXTERIOR', '34')->preciosVenta()->count())->toBe(1);
});

it('explica en palabras simples lo que falta', function () {
    $filas = [
        ['XX', 'Exterior', '34', 18, null, null],
        ['RM', 'Camiseta', '34', 'diez', null, null],
    ];

    $resultados = $this->servicio->previsualizarTodo(crearHojaDePrecios($filas, [['HM', 'Interior', 'Chompa', null, null]]), $this->user);

    expect($resultados['Hermano Miguel']->errores[6])->toContain('usa RM o GL')
        ->and($resultados['Hermano Miguel']->errores[7])->toContain('Precio debe ser un número')
        ->and($resultados['Paquetes']->errores[2])->toContain('Chompa no está en la hoja');
});

it('acepta la pestaña de conjuntos con el nombre nuevo "Conjuntos"', function () {
    $ruta = crearHojaDePrecios(filasHermanoMiguel(), paquetesHermanoMiguel(), hojaConjuntos: 'Conjuntos');
    $resultados = $this->servicio->confirmarTodo($ruta, $this->user);

    expect($resultados)->toHaveKey('Conjuntos')
        ->and($resultados['Conjuntos']->filasConError)->toBe(0)
        ->and(Kit::query()->where('codigo', 'UEHM-INTERIOR')->exists())->toBeTrue();
});
