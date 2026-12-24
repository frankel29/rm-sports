<?php

/*
 * Archivo: tests/Feature/Revision/VentasEInventarioTest.php
 *
 * Revisión 2: conteos, ventas, caja y pantalla de venta. Cada test describe
 * lo correcto; si falla, el hallazgo REV-xx queda confirmado.
 */

use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Models\MovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Materiales\Models\Material;
use App\Domain\Ventas\Models\Venta;
use App\Domain\Ventas\Services\CajaService;
use App\Domain\Ventas\Services\CatalogoVentaService;
use App\Domain\Ventas\Services\VentaService;
use App\Filament\Pages\Inventario;
use App\Filament\RelationManagers\PreciosVentaRelationManager;
use App\Filament\Resources\Materials\Pages\ListMaterials;
use App\Filament\Resources\Modelos\Pages\ListModelos;
use App\Filament\Resources\Skus\Pages\EditSku;
use App\Filament\Resources\Skus\Pages\ListSkus;
use App\Filament\Vender\Pages\Vender;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Feature\Revision\Escenario;

pest()->group('revision');
uses(Escenario::class);

beforeEach(fn () => $this->montar());

// Conteos ----------------------------------------------------------------------

it('"Conteo inicial" de Productos deja el stock igual a lo contado aunque ya se haya vendido', function () {
    $chompa = $this->producto('Chompa', $this->rm);
    $sku = $this->sku($chompa, '34', 20);
    app(InventarioService::class)->registrar($sku, TipoMovimientoInventario::VENTA, -2, Carbon::today(), $this->vendedor);

    $pagina = Livewire::actingAs($this->adminRm)->test(ListModelos::class)->mountTableAction('conteoInicial', $chompa);
    $fila = array_key_first($pagina->get('mountedActions.0.data.filas'));
    $pagina->set("mountedActions.0.data.filas.{$fila}.cantidad", 10)->callMountedTableAction();

    expect($this->stockDe($sku))->toBe(10.0);
});

it('"Conteo inicial" de Materiales deja el stock igual a lo contado aunque ya haya un ajuste', function () {
    $tela = Material::query()->create(['nombre' => 'Gabardina', 'tipo' => 'TELA', 'unidad' => 'M', 'responsable_id' => $this->rm->id]);
    $lista = Livewire::actingAs($this->adminRm)->test(ListMaterials::class);
    $lista->callTableAction('registrarAjuste', $tela, data: ['cantidad' => 5, 'fecha_hecho' => today()->toDateString(), 'fecha' => today()->toDateString(), 'nota' => 'Llegó tela', 'motivo' => 'Llegó tela'])->assertHasNoTableActionErrors();
    $lista->callTableAction('conteoInicial', $tela, data: ['cantidad' => 12, 'fecha_conteo' => today()->toDateString(), 'ubicacion' => 'TALLER'])->assertHasNoTableActionErrors();

    expect((float) $tela->movimientos()->sum('cantidad'))->toBe(12.0);
});

it('KAR-04: el ajuste de una talla exige el motivo', function () {
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', 20, 5);

    Livewire::actingAs($this->adminRm)->test(ListSkus::class)
        ->callTableAction('registrarAjuste', $sku, data: ['cantidad' => 1])
        ->assertHasTableActionErrors();

    expect($this->stockDe($sku))->toBe(5.0);
});

it('un número enorme en Inventario avisa, no rompe la pantalla', function () {
    $chompa = $this->producto('Chompa', $this->rm);
    $sku = $this->sku($chompa, '34', 20, 5);

    Livewire::actingAs($this->adminRm)->test(Inventario::class)
        ->call('elegirColegio', $this->colegio->id)->call('irA', 'contar')->call('elegirProducto', $chompa->id)
        ->set('cantidades', [$sku->id => '99999999999999'])
        ->call('guardar');

    expect($this->stockDe($sku))->toBe(5.0);
});

it('un arreglo raro en cantidades no rompe la pantalla ni guarda nada', function () {
    $chompa = $this->producto('Chompa', $this->rm);
    $sku = $this->sku($chompa, '34', 20, 5);

    Livewire::actingAs($this->adminRm)->test(Inventario::class)
        ->call('elegirColegio', $this->colegio->id)->call('irA', 'contar')->call('elegirProducto', $chompa->id)
        ->set('cantidades', [$sku->id => ['x' => 1]])
        ->call('guardar');

    expect($this->stockDe($sku))->toBe(5.0);
});

// Pantalla de venta --------------------------------------------------------------

it('VEN-10: si se borra una talla que está en la lista, el vendedor puede seguir usando la pantalla', function () {
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', 20);
    $pantalla = Livewire::actingAs($this->vendedor)->test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$sku->modelo_id)
        ->call('tocarTalla', $sku->talla_id);
    expect($pantalla->get('lista'))->toHaveCount(1);

    $sku->preciosVenta()->delete();
    $sku->delete();

    $pantalla->call('irA', 'vender')->assertSuccessful();
});

it('un producto desactivado que estaba en la lista no se cobra', function () {
    $modelo = $this->producto('Chompa', $this->rm);
    $sku = $this->sku($modelo, '34', 20, 5);
    $pantalla = Livewire::actingAs($this->vendedor)->test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$modelo->id)
        ->call('tocarTalla', $sku->talla_id);
    $modelo->update(['activo' => false]);
    $pantalla->call('cobrar');

    expect(Venta::query()->count())->toBe(0);
});

it('una cantidad enorme al cobrar avisa, no rompe la pantalla', function () {
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', 20);
    $pantalla = Livewire::actingAs($this->vendedor)->test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$sku->modelo_id)
        ->call('tocarTalla', $sku->talla_id)
        ->set('lista.0.cantidad', 99999999999)
        ->call('cobrar');

    expect(Venta::query()->count())->toBe(0);
});

it('un precio o una cantidad con forma rara (manipulados) no se cobran ni rompen la pantalla', function (string $campo, mixed $valor) {
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', 20, 5);
    $pantalla = Livewire::actingAs($this->vendedor)->test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)->call('elegirProducto', 'm'.$sku->modelo_id)->call('tocarTalla', $sku->talla_id)
        ->set("lista.0.{$campo}", $valor)->call('cobrar')->assertSuccessful();

    expect((float) (Venta::query()->sum('total')))->toBeIn([0.0, 20.0]);
})->with([
    'cantidad decimal' => ['cantidad', '1.9'],
    'cantidad negativa' => ['cantidad', -3],
    'precio negativo' => ['precio', '-5'],
    'precio científico' => ['precio', '1e5'],
    'precio arreglo' => ['precio', ['x' => 1]],
]);

it('no se puede vender desarmando un producto ajeno a la pieza', function () {
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', 20, 5);
    $otro = $this->sku($this->producto('Saco', $this->gl), '34', 30, 5);
    Livewire::actingAs($this->vendedor)->test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)->call('elegirProducto', 'm'.$sku->modelo_id)->call('tocarTalla', $sku->talla_id)
        ->set('lista.0.desarmar_sku_id', $otro->id)->call('cobrar');

    expect(Venta::query()->count())->toBe(0)->and($this->stockDe($otro))->toBe(5.0);
});

it('un conjunto con precio propio se puede vender aunque sus piezas no tengan precio suelto', function () {
    [$camiseta, $medias] = [$this->producto('Camiseta', $this->rm), $this->producto('Pantaloneta', $this->rm)];
    $this->sku($camiseta);
    $this->sku($medias);
    $kit = $this->conjunto('Interior', $this->rm, [$camiseta, $medias]);
    app(PrecioVentaService::class)->registrar($kit, 13.5, true, Carbon::parse('2026-01-01'), $this->rm);

    $mostrado = collect(app(CatalogoVentaService::class)->productos($this->colegio))->firstWhere('es_conjunto', true)['tallas'][0]['precio'];
    $total = app(VentaService::class)->cotizar([['kit_id' => $kit->id, 'talla_id' => $this->laTalla('34')->id]])['total'];

    expect($mostrado)->toBe('13.50')->and($total)->toBe('13.50');
});

it('la pantalla de venta se entera al instante de lo que cambia fuera del inventario', function (string $caso) {
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', 20);
    $this->sku($sku->modelo, '36', 20);
    app(PrecioVentaService::class)->registrar($sku, 25, true, Carbon::tomorrow(), $this->rm);
    $this->travelTo(Carbon::today()->setTime(23, 50));
    $leer = fn () => app(CatalogoVentaService::class)->productos($this->colegio);
    $leer();

    match ($caso) {
        'nombre de prenda' => (function () use ($sku) {
            $this->travel(1)->minutes();
            $sku->modelo->prenda->update(['nombre' => 'Chompa térmica']);
        })(),
        'talla borrada' => $this->laTalla('36')->skus()->get()->each->delete(),
        'medianoche' => $this->travelTo(Carbon::tomorrow()->setTime(0, 5)),
    };

    $producto = $leer()[0];
    match ($caso) {
        'nombre de prenda' => expect($producto['nombre'])->toBe('Chompa térmica'),
        'talla borrada' => expect($producto['tallas'])->toHaveCount(1),
        'medianoche' => expect($producto['tallas'][0]['precio'])->toBe('25.00'),
    };
})->with(['nombre de prenda', 'talla borrada', 'medianoche']);

it('borrar un precio mal escrito hoy se ve al instante en la pantalla de venta', function () {
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', 20);
    $error = app(PrecioVentaService::class)->registrar($sku, 200, true, Carbon::today(), $this->rm);
    app(CatalogoVentaService::class)->productos($this->colegio);
    $this->travel(5)->minutes();

    Livewire::actingAs($this->adminRm)
        ->test(PreciosVentaRelationManager::class, ['ownerRecord' => $sku, 'pageClass' => EditSku::class])
        ->callTableAction('delete', $error);

    expect(app(CatalogoVentaService::class)->productos($this->colegio)[0]['tallas'][0]['precio'])->toBe('20.00');
});

it('los botones de dos sacos de distinto color no se ven iguales', function () {
    $this->sku($this->producto('Saco', $this->gl, color: 'Azul'), '40', 20);
    $this->sku($this->producto('Saco', $this->gl, color: 'Rojo'), '40', 25);

    $nombres = array_column(app(CatalogoVentaService::class)->productos($this->colegio), 'nombre');
    expect(array_unique($nombres))->toHaveCount(2);
});

// Dinero, caja y anulación ---------------------------------------------------------

it('el reparto RM/GL siempre suma el total, con cualquier precio y cantidad', function () {
    $piezas = [$this->producto('Camiseta', $this->rm), $this->producto('Pantaloneta', $this->rm), $this->producto('Medias', $this->gl)];
    foreach ([[6.33], [5.17], [2.01]] as $i => [$precio]) {
        $this->sku($piezas[$i], '34', $precio);
    }
    $kit = $this->conjunto('Interior', $this->rm, $piezas);
    app(PrecioVentaService::class)->registrar($kit, 11.99, true, Carbon::parse('2026-01-01'), $this->rm);
    app(PrecioVentaService::class)->registrar($kit->componentes()->latest('id')->first(), 1.49, true, Carbon::parse('2026-01-01'), $this->rm);

    foreach ([1, 2, 3, 7] as $cantidad) {
        foreach ([null, '0', '1.49', '9.99', '10.01', '13.37'] as $precio) {
            $item = ['kit_id' => $kit->id, 'talla_id' => $this->laTalla('34')->id, 'cantidad' => $cantidad] + ($precio === null ? [] : ['precio' => $precio]);
            $r = app(VentaService::class)->cotizar([$item]);
            $centavos = fn ($v) => (int) round(((float) $v) * 100);
            expect(array_sum(array_map($centavos, $r['por_responsable'])))->toBe($centavos($r['total']))
                ->and($centavos($r['total']))->toBe($centavos($precio ?? '11.99') * $cantidad)
                ->and(min(array_map($centavos, $r['por_responsable'])))->toBeGreaterThanOrEqual(0);
        }
    }
});

it('CAJ-05: ventas a las 23:50 y a las 00:10 de Ecuador quedan cada una en la caja de su día', function () {
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', 20, 5);
    $vender = function (string $hora) use ($sku) {
        $this->travelTo(Carbon::parse($hora, 'America/Guayaquil'));
        app(CajaService::class)->asegurarDeHoy($this->vendedor);

        return app(VentaService::class)->confirmar([['sku_id' => $sku->id]], $this->vendedor);
    };
    $noche = $vender('2026-12-28 23:50');
    $madrugada = $vender('2026-12-29 00:10');

    expect($noche->fecha_hecho->toDateString())->toBe('2026-12-28')
        ->and($noche->caja->fecha->toDateString())->toBe('2026-12-28')
        ->and($madrugada->caja->fecha->toDateString())->toBe('2026-12-29')
        ->and($noche->caja->fresh()->estaAbierta())->toBeFalse();
});

it('anular dos veces la misma venta con copias viejas no duplica la devolución', function () {
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', 20, 5);
    app(CajaService::class)->asegurarDeHoy($this->vendedor);
    $venta = app(VentaService::class)->confirmar([['sku_id' => $sku->id]], $this->vendedor);
    [$a, $b] = [Venta::query()->find($venta->id), Venta::query()->find($venta->id)];
    app(VentaService::class)->anular($a, $this->vendedor, 'Error');

    try {
        app(VentaService::class)->anular($b, $this->vendedor, 'Error');
    } catch (InvalidArgumentException) {
    }

    expect($this->stockDe($sku))->toBe(5.0);
});

it('una venta anulada conserva quién y por qué, y el kardex cuadra', function () {
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', 20, 5);
    $pantalla = Livewire::actingAs($this->vendedor)->test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)->call('elegirProducto', 'm'.$sku->modelo_id)->call('tocarTalla', $sku->talla_id)->call('cobrar');
    $venta = Venta::query()->sole();
    $pantalla->callAction('anular', data: ['motivo' => ''], arguments: ['venta' => $venta->id])->assertHasActionErrors(['motivo'])->call('unmountAction');
    expect($venta->fresh()->estaAnulada())->toBeFalse();
    $pantalla->callAction('anular', data: ['motivo' => 'Se registró dos veces'], arguments: ['venta' => $venta->id]);

    expect($venta->fresh()->anulada_por)->toBe($this->vendedor->id)
        ->and((float) MovimientoInventario::query()->withoutGlobalScopes()->where('sku_id', $sku->id)->sum('cantidad'))->toBe(5.0);
});

it('una línea creada después de abrir la caja también se cuenta en lo vendido hoy', function () {
    app(CajaService::class)->asegurarDeHoy($this->vendedor);
    $nueva = Responsable::query()->create(['codigo' => 'XX', 'nombre' => 'Nueva']);
    $sku = $this->sku($this->producto('Gorra', $nueva), '34', 8);
    app(VentaService::class)->confirmar([['sku_id' => $sku->id]], $this->vendedor);

    expect((float) app(CajaService::class)->resumen(app(CajaService::class)->abiertaDeHoy())->sum('vendido'))->toBe(8.0);
});
