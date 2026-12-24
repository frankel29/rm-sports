<?php

/*
 * Archivo: tests/Unit/Domain/Catalogo/SkuGeneratorServiceTest.php
 *
 * Tests de SkuGeneratorService: rango inclusivo, idempotencia, "de cuánto en
 * cuánto" y tallas que no son número.
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\SkuGeneratorService;

beforeEach(function () {
    $this->skuGenerator = app(SkuGeneratorService::class);

    $responsable = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    $colegio = Colegio::query()->create(['codigo' => 'COL', 'nombre' => 'Colegio']);
    $prenda = Prenda::query()->create(['codigo' => 'PRENDA', 'nombre' => 'Prenda', 'categoria' => 'DEPORTIVO']);

    $this->modelo = Modelo::query()->create([
        'codigo' => 'MOD-1',
        'colegio_id' => $colegio->id,
        'prenda_id' => $prenda->id,
        'tipo_abastecimiento' => 'FABRICADO',
        'responsable_id' => $responsable->id,
    ]);

    foreach ([4, 6, 8, 10, 12] as $i => $codigo) {
        Talla::query()->create(['codigo' => (string) $codigo, 'orden' => $i + 1, 'tipo' => 'NUMERICA']);
    }
});

it('genera un SKU por cada talla dentro del rango, inclusive', function () {
    $desde = Talla::query()->where('codigo', '6')->first();
    $hasta = Talla::query()->where('codigo', '10')->first();

    $skus = $this->skuGenerator->generarParaModelo($this->modelo, $desde, $hasta);

    expect($skus)->toHaveCount(3) // 6, 8, 10
        ->and(Sku::query()->where('modelo_id', $this->modelo->id)->pluck('codigo')->sort()->values()->all())
        ->toBe(["{$this->modelo->codigo}-10", "{$this->modelo->codigo}-6", "{$this->modelo->codigo}-8"]);
});

it('es idempotente: generar dos veces no duplica SKUs', function () {
    $desde = Talla::query()->where('codigo', '4')->first();
    $hasta = Talla::query()->where('codigo', '8')->first();

    $this->skuGenerator->generarParaModelo($this->modelo, $desde, $hasta);
    $this->skuGenerator->generarParaModelo($this->modelo, $desde, $hasta);

    expect(Sku::query()->where('modelo_id', $this->modelo->id)->count())->toBe(3);
});

it('lanza una excepción si la talla desde tiene un orden mayor que la talla hasta', function () {
    $desde = Talla::query()->where('codigo', '10')->first();
    $hasta = Talla::query()->where('codigo', '6')->first();

    expect(fn () => $this->skuGenerator->generarParaModelo($this->modelo, $desde, $hasta))
        ->toThrow(InvalidArgumentException::class);
});

describe('de cuánto en cuánto', function () {
    beforeEach(function () {
        // Tallas de exteriores ya creadas (orden = su número, como las crea la hoja de precios).
        foreach ([28, 30, 32, 34, 36, 38, 40, 42, 44] as $numero) {
            Talla::query()->create(['codigo' => (string) $numero, 'orden' => $numero, 'tipo' => 'NUMERICA']);
        }
    });

    it('un saco de 40 a 75 de 5 en 5 no recibe la 42 ni la 44 de los exteriores', function () {
        $setenta = Talla::query()->create(['codigo' => '75', 'orden' => 75, 'tipo' => 'NUMERICA']);
        $saco = $this->modelo;
        $saco->update(['talla_desde_id' => Talla::query()->where('codigo', '40')->value('id'), 'talla_hasta_id' => $setenta->id, 'talla_paso' => 5]);

        $nuevos = $this->skuGenerator->sincronizarRango($saco);

        expect($nuevos)->toBe(8)
            ->and($saco->skus()->with('talla')->get()->pluck('talla.codigo')->sort(SORT_NUMERIC)->values()->all())
            ->toBe(['40', '45', '50', '55', '60', '65', '70', '75']);
    });

    it('crea las tallas que falten con su número como orden', function () {
        $this->skuGenerator->generarParaModelo(
            $this->modelo,
            Talla::query()->where('codigo', '40')->first(),
            Talla::query()->create(['codigo' => '50', 'orden' => 50, 'tipo' => 'NUMERICA']),
            5,
        );

        expect(Talla::query()->where('codigo', '45')->value('orden'))->toBe(45);
    });

    it('un exterior de 28 a 44 de 2 en 2 no recibe la 45 de los sacos', function () {
        Talla::query()->create(['codigo' => '45', 'orden' => 45, 'tipo' => 'NUMERICA']);

        $skus = $this->skuGenerator->generarParaModelo(
            $this->modelo,
            Talla::query()->where('codigo', '28')->first(),
            Talla::query()->where('codigo', '44')->first(),
            2,
        );

        expect($skus)->toHaveCount(9)
            ->and($skus->contains(fn (Sku $s) => $s->talla->codigo === '45'))->toBeFalse();
    });

    it('no sirve con tallas que no son un número', function () {
        $cuatro = Talla::query()->create(['codigo' => '4-6', 'orden' => 4, 'tipo' => 'NUMERICA']);

        $this->skuGenerator->generarParaModelo($this->modelo, $cuatro, Talla::query()->where('codigo', '28')->first(), 2);
    })->throws(InvalidArgumentException::class);
});
