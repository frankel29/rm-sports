<?php

/*
 * Archivo: tests/Feature/Revision/Escenario.php
 *
 * Datos comunes de los tests de la revisión 2 (docs/pruebas/revision-2.md):
 * las dos líneas, una cuenta por rol y atajos para crear productos, tallas,
 * precios y stock.
 */

namespace Tests\Feature\Revision;

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Inventario\Enums\TipoMovimientoInventario;
use App\Domain\Inventario\Services\InventarioService;
use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Support\Carbon;

trait Escenario
{
    public Responsable $rm;

    public Responsable $gl;

    public User $general;

    public User $adminRm;

    public User $adminGl;

    public User $vendedor;

    public User $taller;

    public Colegio $colegio;

    public function montar(): void
    {
        $this->rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'Deportiva']);
        $this->gl = Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'No deportiva']);
        $this->general = User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => null]);
        $this->adminRm = User::factory()->conRol(RolUsuario::ADMIN, RolUsuario::VENDEDOR)->create(['responsable_id' => $this->rm->id]);
        $this->adminGl = User::factory()->conRol(RolUsuario::ADMIN, RolUsuario::VENDEDOR)->create(['responsable_id' => $this->gl->id]);
        $this->vendedor = User::factory()->conRol(RolUsuario::VENDEDOR)->create();
        $this->taller = User::factory()->conRol(RolUsuario::TALLER)->create();
        $this->colegio = Colegio::query()->create(['nombre' => 'Unidad Educativa Hermano Miguel']);
    }

    public function producto(string $nombre, Responsable $linea, string $tipo = 'FABRICADO', ?Colegio $colegio = null, ?string $color = null): Modelo
    {
        $prenda = Prenda::query()->where('nombre', $nombre)->first()
            ?? Prenda::query()->create(['nombre' => $nombre, 'categoria' => 'DEPORTIVO']);

        return Modelo::query()->create([
            'colegio_id' => ($colegio ?? $this->colegio)->id,
            'prenda_id' => $prenda->id,
            'color' => $color,
            'tipo_abastecimiento' => $tipo,
            'responsable_id' => $linea->id,
        ]);
    }

    public function laTalla(string $codigo): Talla
    {
        return Talla::query()->where('codigo', $codigo)->first()
            ?? Talla::query()->create(['codigo' => $codigo, 'orden' => (int) $codigo, 'tipo' => 'NUMERICA']);
    }

    /** La talla de un producto, con precio y stock si se dan. */
    public function sku(Modelo $modelo, string $talla = '34', ?float $precio = null, ?int $stock = null, string $desde = '2026-01-01'): Sku
    {
        $sku = Sku::query()->create(['modelo_id' => $modelo->id, 'talla_id' => $this->laTalla($talla)->id]);

        if ($precio !== null) {
            app(PrecioVentaService::class)->registrar($sku, $precio, true, Carbon::parse($desde), $modelo->responsable);
        }

        if ($stock !== null) {
            app(InventarioService::class)->registrar($sku, TipoMovimientoInventario::INVENTARIO_INICIAL, $stock, Carbon::parse($desde), $this->general);
        }

        return $sku;
    }

    /** @param  array<int, Modelo>  $piezas */
    public function conjunto(string $nombre, Responsable $linea, array $piezas): Kit
    {
        $kit = Kit::query()->create(['colegio_id' => $this->colegio->id, 'nombre' => $nombre, 'responsable_id' => $linea->id]);

        foreach ($piezas as $pieza) {
            $kit->componentes()->create(['modelo_id' => $pieza->id, 'cantidad' => 1]);
        }

        return $kit;
    }

    public function stockDe(Sku $sku): float
    {
        return app(InventarioService::class)->stock($sku);
    }
}
