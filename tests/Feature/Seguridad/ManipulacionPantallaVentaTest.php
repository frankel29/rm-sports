<?php

/*
 * Archivo: tests/Feature/Seguridad/ManipulacionPantallaVentaTest.php
 *
 * Tests contra manipulación de la pantalla de venta desde el navegador
 * (precio de la hoja, cantidades, precios con letras, tallas del cambio,
 * métodos internos).
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Ventas\Models\CambioTalla;
use App\Domain\Ventas\Models\Venta;
use App\Enums\RolUsuario;
use App\Filament\Vender\Pages\Vender;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/**
 * La lista de la pantalla de venta viaja por el navegador: alguien con
 * herramientas de desarrollador puede cambiarla. Estas pruebas simulan eso.
 */
beforeEach(function () {
    $rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM', 'activo' => true]);
    $this->colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    $prenda = Prenda::query()->create(['nombre' => 'Exterior', 'categoria' => 'DEPORTIVO']);
    $this->exterior = Modelo::query()->create(['colegio_id' => $this->colegio->id, 'prenda_id' => $prenda->id, 'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $rm->id]);

    $otraPrenda = Prenda::query()->create(['nombre' => 'Camiseta', 'categoria' => 'DEPORTIVO']);
    $this->camiseta = Modelo::query()->create(['colegio_id' => $this->colegio->id, 'prenda_id' => $otraPrenda->id, 'tipo_abastecimiento' => 'FABRICADO', 'responsable_id' => $rm->id]);

    foreach ([[$this->exterior, '34', 18.00], [$this->exterior, '36', 19.00], [$this->camiseta, '34', 7.00]] as [$modelo, $codigo, $precio]) {
        $talla = Talla::query()->firstOrCreate(['codigo' => $codigo], ['orden' => (int) $codigo, 'tipo' => 'NUMERICA']);
        $sku = Sku::query()->create(['modelo_id' => $modelo->id, 'talla_id' => $talla->id]);
        app(PrecioVentaService::class)->registrar($sku, $precio, true, Carbon::parse('2026-01-01'), $rm);
    }

    $this->t34 = Talla::query()->where('codigo', '34')->value('id');
    $this->actingAs(User::factory()->conRol(RolUsuario::VENDEDOR)->create());
    $this->pagina = fn () => Livewire::test(Vender::class)
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProducto', 'm'.$this->exterior->id)
        ->call('tocarTalla', $this->t34);
});

it('el precio de la hoja lo pone el sistema: cambiarlo en el navegador no altera lo cobrado', function () {
    ($this->pagina)()
        ->set('lista.0.precio_hoja', '1.00') // intenta inflar la "rebaja"
        ->call('cobrar');

    $venta = Venta::query()->sole();

    expect($venta->total)->toBe('18.00')
        ->and($venta->total_descuento)->toBe('0.00');
});

it('no acepta cantidades cero o negativas aunque se fuercen', function (int $cantidad) {
    ($this->pagina)()
        ->set('lista.0.cantidad', $cantidad)
        ->call('cobrar')
        ->assertNotified('No se pudo registrar la venta');

    expect(Venta::query()->count())->toBe(0);
})->with([0, -3]);

it('un precio escrito con letras que llega directo no se cobra', function () {
    ($this->pagina)()
        ->set('lista.0.precio', 'gratis')
        ->call('cobrar');

    expect(Venta::query()->sole()->total)->toBe('18.00');
});

it('el cambio de talla solo acepta tallas del producto elegido', function () {
    $camiseta34 = Sku::query()->where('modelo_id', $this->camiseta->id)->value('id');
    $exterior34 = Sku::query()->where('modelo_id', $this->exterior->id)->where('talla_id', $this->t34)->value('id');

    Livewire::test(Vender::class)
        ->call('irA', 'cambio')
        ->call('elegirColegio', $this->colegio->id)
        ->call('elegirProductoCambio', 'm'.$this->exterior->id)
        ->set('cambioDevuelve', $exterior34)
        ->set('cambioLleva', $camiseta34) // otra prenda, forzada
        ->call('registrarCambio')
        ->assertNotified('Elige la talla que devuelve y la que se lleva.');

    expect(CambioTalla::query()->count())->toBe(0);
});

it('los cálculos internos de la pantalla no se pueden llamar desde el navegador', function (string $metodo) {
    expect(fn () => ($this->pagina)()->call($metodo))->toThrow(Exception::class);
})->with(['items', 'aItem', 'detalleVenta', 'repartoTexto', 'porLinea', 'anotarNoHabia']);
