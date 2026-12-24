<?php

/*
 * Archivo: tests/Feature/Integracion/DiaDeVentaTest.php
 *
 * Test de integración de un día completo: carga → venta → anulación → conteo,
 * con códigos y reparto RM/GL correctos.
 */

use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Importacion\ImportarPlantillaService;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Ventas\Models\Venta;
use App\Enums\RolUsuario;
use App\Filament\Pages\Inventario;
use App\Filament\Vender\Pages\Vender;
use App\Models\User;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Un día completo, como lo vive la familia: el administrador carga la hoja
 * de precios, la vendedora vende y anula, y el administrador cuenta.
 */
it('hoja de precios → venta → anulación → conteo, con códigos y reparto correctos', function () {
    Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM', 'activo' => true]);
    Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'GL', 'activo' => true]);
    $admin = User::factory()->conRol(RolUsuario::ADMIN)->create();
    $vendedora = User::factory()->conRol(RolUsuario::VENDEDOR)->create();

    // 1. Hoja de precios del Hermano Miguel.
    $libro = new Spreadsheet;
    $hoja = $libro->getActiveSheet()->setTitle('Hermano Miguel');
    $hoja->fromArray([
        ['Colegio', 'Unidad Educativa Hermano Miguel'], ['Sigla', 'HM'], ['Fecha del conteo', '20/10/2026'], [],
        ['Línea', 'Producto', 'Talla', 'Precio', 'Cantidad que hay', 'Notas'],
        ['RM', 'Exterior', '34', 18, 2, null],
        ['RM', 'Interior', '36', 13.5, null, null],
        ['RM', 'Camiseta', '36', 7, 3, null],
        ['RM', 'Pantaloneta', '36', 6, 3, null],
        ['GL', 'Medias', '6-8', 2, 4, null],
    ]);
    $conjuntos = $libro->createSheet()->setTitle('Conjuntos');
    $conjuntos->fromArray([
        ['Colegio (sigla)', 'Conjunto', 'Lleva', 'Parte fija de la otra línea', 'Notas'],
        ['HM', 'Interior', 'Camiseta', null, null],
        [null, null, 'Pantaloneta', null, null],
        [null, null, 'Medias', 1.5, null],
    ]);
    $ruta = storage_path('app/test-dia-'.uniqid().'.xlsx');
    (new Xlsx($libro))->save($ruta);

    $resultados = app(ImportarPlantillaService::class)->confirmarTodo($ruta, $admin);
    foreach ($resultados as $nombre => $resultado) {
        expect($resultado->filasConError)->toBe(0, "{$nombre}: ".json_encode($resultado->errores));
    }

    $exterior = Modelo::query()->where('codigo', 'UEHM-EXTERIOR')->sole();
    $medias = Modelo::query()->where('codigo', 'UEHM-MEDIAS')->sole();
    $interior = Kit::query()->where('codigo', 'UEHM-INTERIOR')->sole();
    $sku = fn (Modelo $m, string $talla) => Sku::query()->where('modelo_id', $m->id)->whereHas('talla', fn ($q) => $q->where('codigo', $talla))->sole();
    $stock = fn (Modelo $m, string $talla) => app(InventarioService::class)->stock($sku($m, $talla));

    expect($sku($medias, '6-8')->codigo)->toBe('UEHM-MEDIAS-6_8');

    // 2. La vendedora vende un exterior con rebaja y un interior.
    $this->actingAs($vendedora);
    $pantalla = Livewire::test(Vender::class)
        ->call('elegirColegio', $exterior->colegio_id)
        ->call('elegirProducto', 'm'.$exterior->id)
        ->call('tocarTalla', $sku($exterior, '34')->talla_id)
        ->set('lista.0.precio', '17')
        ->call('elegirProducto', 'k'.$interior->id)
        ->call('elegirAparte', $medias->id, $sku($medias, '6-8')->talla_id)
        ->call('tocarTalla', $sku(Modelo::query()->where('codigo', 'UEHM-CAMISETA')->sole(), '36')->talla_id)
        ->assertSee('RM $29,00')
        ->assertSee('GL $1,50')
        ->call('cobrar');

    $venta = Venta::query()->sole();
    expect($venta->total)->toBe('30.50')
        ->and($stock($exterior, '34'))->toBe(1.0)
        ->and($stock($medias, '6-8'))->toBe(3.0);

    // 3. La anula por error y todo vuelve al inventario.
    $pantalla->call('irA', 'hoy')->callAction('anular', ['motivo' => 'Prueba'], ['venta' => $venta->id]);
    expect($stock($exterior, '34'))->toBe(2.0);

    // 4. El administrador cuenta: había 1 exterior 34, no 2.
    $this->actingAs($admin);
    Livewire::test(Inventario::class)
        ->call('irA', 'contar')
        ->call('elegirColegio', $exterior->colegio_id)
        ->call('elegirProducto', $exterior->id)
        ->set('cantidades.'.$sku($exterior, '34')->id, '1')
        ->call('guardar');

    expect($stock($exterior, '34'))->toBe(1.0);
});
