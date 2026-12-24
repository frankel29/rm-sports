<?php

/*
 * Archivo: tests/Feature/Importacion/ImportarPlantillaTest.php
 *
 * Tests de la importación de la plantilla técnica (fuera del menú, código
 * conservado).
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Importacion\ImportarPlantillaService;
use App\Domain\Importacion\Support\LectorExcel;
use App\Domain\Inventario\Services\InventarioMaterialService;
use App\Domain\Materiales\Models\Material;
use App\Domain\Materiales\Models\Proveedor;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * @param  array<string, array<int, array<string, mixed>>>  $hojas  nombre de hoja => filas (cada fila: columna => valor)
 */
function crearPlantillaDePrueba(array $hojas): string
{
    $spreadsheet = new Spreadsheet;
    $spreadsheet->removeSheetByIndex(0);

    foreach ($hojas as $nombreHoja => $filas) {
        $hoja = $spreadsheet->createSheet();
        $hoja->setTitle($nombreHoja);

        if (empty($filas)) {
            continue;
        }

        $encabezados = array_keys($filas[0]);
        foreach ($encabezados as $col => $nombreColumna) {
            $hoja->setCellValue([$col + 1, 1], $nombreColumna);
        }

        foreach ($filas as $numeroFila => $fila) {
            foreach (array_values($fila) as $col => $valor) {
                $hoja->setCellValue([$col + 1, $numeroFila + 2], $valor);
            }
        }
    }

    $ruta = storage_path('app/test-plantilla-'.uniqid().'.xlsx');
    (new Xlsx($spreadsheet))->save($ruta);

    return $ruta;
}

/**
 * La plantilla técnica ya solo carga proveedores, materiales, costos y gastos.
 * Los productos existen antes (los carga la hoja de precios) y se nombran por
 * su código del sistema; materiales y proveedores, por el código que la
 * plantilla les puso (T-TELA), que el sistema traduce al suyo.
 */
function filasDePruebaValidas(string $codigoModelo): array
{
    return [
        'Proveedores' => [
            ['codigo_proveedor' => 'T-PROV', 'nombre' => 'Proveedor Test', 'ruc' => null, 'telefono' => null, 'que_provee' => 'Telas', 'responsable' => 'RM', 'notas' => null],
        ],
        'Materiales' => [
            ['codigo_material' => 'T-TELA', 'nombre' => 'Gabardina', 'tipo' => 'TELA', 'unidad' => 'M', 'composicion' => null, 'color' => 'Azul', 'ancho_m' => 1.5, 'codigo_proveedor' => 'T-PROV', 'precio_unitario' => 4.5, 'fecha_precio' => '15/08/2026', 'responsable' => 'RM'],
        ],
        'Consumo_por_prenda' => [
            ['codigo_modelo' => $codigoModelo, 'codigo_material' => 'T-TELA', 'talla' => null, 'cantidad' => 1.4, 'unidad' => 'M', 'notas' => null],
        ],
        'Costo_reventa' => [],
        'Mano_de_obra' => [
            ['codigo_prenda' => 'Chompa', 'operacion' => 'CONFECCION', 'como_se_paga' => 'POR_PRENDA', 'valor' => 1.5, 'responsable' => 'RM', 'notas' => null],
        ],
        'Gastos_mensuales' => [
            ['concepto' => 'Arriendo test', 'monto_mensual' => 100, 'responsable' => 'RM', 'notas' => null],
        ],
        'Inventario_materiales' => [
            ['codigo_material' => 'T-TELA', 'cantidad' => 35.5, 'unidad' => 'M', 'ubicacion' => 'TALLER', 'responsable' => 'RM', 'fecha_conteo' => '15/10/2026', 'contado_por' => 'Juan', 'notas' => null],
        ],
    ];
}

beforeEach(function () {
    $rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'GL']);
    $this->user = User::factory()->create();
    $this->servicio = app(ImportarPlantillaService::class);

    $colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    $prenda = Prenda::query()->create(['nombre' => 'Chompa', 'categoria' => 'DEPORTIVO']);
    $this->modelo = Modelo::query()->create([
        'colegio_id' => $colegio->id, 'prenda_id' => $prenda->id,
        'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $rm->id,
    ]);
});

it('previsualiza sin persistir nada y sin errores para un archivo válido', function () {
    $ruta = crearPlantillaDePrueba(filasDePruebaValidas($this->modelo->codigo));

    $resultados = $this->servicio->previsualizarTodo($ruta, $this->user);

    foreach ($resultados as $hoja => $resultado) {
        expect($resultado->filasConError)->toBe(0, "La hoja {$hoja} no debería tener errores en la previsualización");
    }

    expect(Material::query()->count())->toBe(0)
        ->and(Proveedor::query()->count())->toBe(0);
});

it('confirma la importación: el sistema pone sus códigos y traduce los de la plantilla', function () {
    $ruta = crearPlantillaDePrueba(filasDePruebaValidas($this->modelo->codigo));

    $resultados = $this->servicio->confirmarTodo($ruta, $this->user);

    foreach ($resultados as $hoja => $resultado) {
        expect($resultado->filasConError)->toBe(0, "La hoja {$hoja}: ".json_encode($resultado->errores));
    }

    $material = Material::query()->sole();

    expect($this->modelo->codigo)->toBe('UEHM-CHOMPA')
        ->and($material->codigo)->toBe('TELA-GABARDINA-AZUL')
        ->and(Proveedor::query()->sole()->codigo)->toBe('PROVEEDOR_TEST')
        ->and(app(InventarioMaterialService::class)->stock($material))->toBe(35.5)
        ->and((float) $this->modelo->bomLineas()->first()->cantidad)->toBe(1.4)
        ->and($this->modelo->bomLineas()->first()->material_id)->toBe($material->id);
});

it('volver a cargar la misma plantilla no duplica materiales ni proveedores', function () {
    $filas = filasDePruebaValidas($this->modelo->codigo);
    $filas['Consumo_por_prenda'] = [];
    $filas['Inventario_materiales'] = [];
    $filas['Materiales'][0]['precio_unitario'] = null;
    $filas['Materiales'][0]['fecha_precio'] = null;

    $this->servicio->confirmarTodo(crearPlantillaDePrueba($filas), $this->user);
    $this->servicio->confirmarTodo(crearPlantillaDePrueba($filas), $this->user);

    expect(Material::query()->count())->toBe(1)
        ->and(Proveedor::query()->count())->toBe(1);
});

it('una fila inválida se reporta sin bloquear otras hojas, pero no se confirma nada (todo o nada)', function () {
    $filas = filasDePruebaValidas($this->modelo->codigo);
    $filas['Materiales'][] = ['codigo_material' => 'T-MALO', 'nombre' => 'Malo', 'tipo' => 'NO_EXISTE', 'unidad' => 'M', 'responsable' => 'RM'];

    $resultados = $this->servicio->confirmarTodo(crearPlantillaDePrueba($filas), $this->user);

    expect($resultados['Materiales']->filasValidas)->toBe(1)
        ->and($resultados['Materiales']->filasConError)->toBe(1)
        ->and($resultados['Proveedores']->filasConError)->toBe(0)
        ->and(Material::query()->count())->toBe(0)
        ->and(Proveedor::query()->count())->toBe(0);
});

it('avisa que las hojas de colegios, productos y precios ya no se usan', function () {
    $filas = filasDePruebaValidas($this->modelo->codigo);
    $filas['Modelos'] = [['codigo_modelo' => 'T-COL-CHOMPA', 'codigo_colegio' => 'T-COL']];

    $resultados = $this->servicio->confirmarTodo(crearPlantillaDePrueba($filas), $this->user);

    expect($resultados['Modelos']->errores[1])->toContain('hoja de precios')
        ->and(Material::query()->count())->toBe(0);
});

it('ignora las columnas con fórmula de la plantilla y las filas que solo tienen fórmulas', function () {
    $ruta = crearPlantillaDePrueba(['Modelos' => [
        ['codigo_modelo' => 'T-1', 'revision' => '=IF(A2="","","OK")'],
        ['codigo_modelo' => null, 'revision' => '=IF(A3="","","OK")'],
    ]]);

    expect(app(LectorExcel::class)->leerHoja($ruta, 'Modelos'))
        ->toBe([2 => ['codigo_modelo' => 'T-1', 'revision' => null]]);
});
