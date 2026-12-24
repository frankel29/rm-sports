<?php

/*
 * Archivo: tests/Feature/Revision/RendimientoTest.php
 *
 * Revisión 2: el número de consultas de una pantalla no debe crecer con la
 * cantidad de filas (N+1). Compara la misma pantalla con 2 y con 8 filas.
 */

use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Materiales\Models\Material;
use App\Domain\Materiales\Services\PrecioMaterialService;
use App\Domain\Ventas\Services\CajaService;
use App\Domain\Ventas\Services\CatalogoVentaService;
use App\Domain\Ventas\Services\VentaService;
use App\Filament\Pages\Conjuntos;
use App\Filament\Pages\Inventario;
use App\Filament\Resources\Materials\Pages\ListMaterials;
use App\Filament\Resources\Modelos\Pages\EditModelo;
use App\Filament\Resources\Modelos\Pages\ListModelos;
use App\Filament\Resources\Modelos\RelationManagers\SkusRelationManager;
use App\Filament\Resources\Skus\Pages\ListSkus;
use App\Filament\Resources\Tallas\Pages\ListTallas;
use App\Filament\Vender\Pages\Vender;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Revision\Escenario;

pest()->group('revision');
uses(Escenario::class);

beforeEach(function () {
    $this->montar();
    $this->actingAs($this->general);
    $this->n = 0;

    // Cada fila: un producto con su talla nueva, precio, stock, material y conjunto.
    $this->agregar = function (int $filas) {
        $this->principal ??= $this->producto('Principal', $this->rm);
        for ($i = 0; $i < $filas; $i++) {
            $n = ++$this->n;
            $talla = (string) (20 + $n);
            $sku = $this->sku($this->producto("Prenda {$n}", $this->rm), $talla, 10, 5);
            $this->sku($this->principal, $talla, 10, 5);
            $this->conjunto("Conjunto {$n}", $this->rm, [$sku->modelo, $this->principal]);
            $material = Material::query()->create(['nombre' => "Tela {$n}", 'tipo' => 'TELA', 'unidad' => 'M', 'responsable_id' => $this->rm->id]);
            app(PrecioMaterialService::class)->registrar($material, 4, Carbon::parse('2026-01-01'));
            app(CajaService::class)->asegurarDeHoy($this->vendedor);
            app(VentaService::class)->confirmar([['sku_id' => $sku->id]], $this->vendedor);
        }
    };

    $this->consultas = function (Closure $pantalla): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $pantalla();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
});

it('las consultas no crecen con las filas', function (string $pantalla) {
    $abrir = [
        'Productos' => fn () => Livewire::test(ListModelos::class),
        'Pestaña Tallas' => fn () => Livewire::test(SkusRelationManager::class, ['ownerRecord' => $this->principal->fresh(), 'pageClass' => EditModelo::class]),
        'Modal Precios' => fn () => Livewire::test(ListModelos::class)->mountTableAction('precios', $this->principal),
        'Modal Conteo inicial' => fn () => Livewire::test(ListModelos::class)->mountTableAction('conteoInicial', $this->principal),
        'Materiales' => fn () => Livewire::test(ListMaterials::class),
        'Tallas de productos' => fn () => Livewire::test(ListSkus::class),
        'Tallas' => fn () => Livewire::test(ListTallas::class),
        'Conjuntos' => fn () => Livewire::test(Conjuntos::class),
        'Inventario' => fn () => Livewire::test(Inventario::class)->call('elegirColegio', $this->colegio->id),
        'Vender' => fn () => Livewire::test(Vender::class)->call('elegirColegio', $this->colegio->id),
        'Vender después de una venta' => function () {
            Cache::flush();
            Livewire::test(Vender::class)->call('elegirColegio', $this->colegio->id);
        },
        'Ventas de hoy' => fn () => Livewire::test(Vender::class)->call('irA', 'hoy'),
    ][$pantalla];

    ($this->agregar)(2);
    $abrir();
    $con2 = ($this->consultas)($abrir);
    ($this->agregar)(6);
    $abrir();
    $con8 = ($this->consultas)($abrir);

    expect($con8)->toBeLessThanOrEqual($con2 + 2, "{$pantalla}: {$con2} consultas con 2 filas, {$con8} con 8");
})->with(['Productos', 'Pestaña Tallas', 'Modal Precios', 'Modal Conteo inicial', 'Materiales', 'Tallas de productos', 'Tallas', 'Conjuntos', 'Inventario', 'Vender', 'Vender después de una venta', 'Ventas de hoy']);

it('la caché del catálogo de venta no acumula una copia vieja por cada movimiento', function () {
    config(['cache.default' => 'database']);
    DB::table('cache')->delete();
    $sku = $this->sku($this->producto('Chompa', $this->rm), '34', 20, 5);
    $servicio = app(CatalogoVentaService::class);

    for ($i = 0; $i < 5; $i++) {
        app(InventarioService::class)->registrar($sku, TipoMovimientoInventario::AJUSTE, 1, Carbon::today(), $this->general, nota: 'x');
        $servicio->productos($this->colegio);
    }

    expect(DB::table('cache')->where('key', 'like', '%catalogo-venta%')->count())->toBe(1);
});
