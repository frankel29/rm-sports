<?php

/*
 * Archivo: app/Filament/Pages/Inventario.php
 *
 * Pantalla "Inventario" (primera pantalla del panel, pensada para celular).
 * Qué hace, por colegio:
 *  - "Cuánto hay": cada producto con sus tallas y lo que queda (rojo = negativo)
 *    y la lista de piezas sin su par con el botón "Armar".
 *  - "Contar": se escribe lo contado; el sistema registra solo la diferencia.
 *  - "Llegó mercadería": suma lo confeccionado o lo comprado.
 * Cada administrador de línea ve solo los productos de su línea.
 * Corregido BUG-02 (2026-12-22): el stock suma todos los movimientos de la
 * talla, sin importar la línea guardada en cada uno.
 * Corregido BUG-07 (2026-12-23): estaba oculto por BUG-02; las partes de otra
 * línea se cargan sin el filtro.
 */

namespace App\Filament\Pages;

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Inventario\Services\InventarioService;
use App\Domain\Inventario\Services\PiezasSueltasService;
use App\Support\NombreProducto;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Computed;

/**
 * Inventario desde el celular, en palabras de la familia: por colegio, cuánto
 * queda de cada producto y talla; contar (el sistema registra la
 * diferencia) y anotar lo que llegó o se terminó de confeccionar. Cada
 * administrador ve solo los productos de su línea.
 */
class Inventario extends Page
{
    protected string $view = 'filament.pages.inventario';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?string $navigationLabel = 'Inventario';

    protected static ?string $title = 'Inventario';

    protected static ?int $navigationSort = -10;

    protected Width|string|null $maxContentWidth = Width::ThreeExtraLarge;

    /** ver | contar | llego */
    public string $modo = 'ver';

    public ?int $colegioId = null;

    public ?int $modeloId = null;

    /** sku_id => cantidad escrita */
    public array $cantidades = [];

    #[Computed]
    public function colegios(): Collection
    {
        return Colegio::query()
            ->where('activo', true)
            ->whereHas('modelos', fn ($q) => $q->where('activo', true))
            ->orderBy('nombre')
            ->get();
    }

    #[Computed]
    public function colegio(): ?Colegio
    {
        return $this->colegioId ? $this->colegios->firstWhere('id', $this->colegioId) : null;
    }

    /**
     * Productos del colegio (solo los de la línea del administrador) con sus
     * tallas y cuántos quedan.
     *
     * @return Collection<int, array{id: int, nombre: string, linea: string, total: float, tallas: array<int, array{sku_id: int, talla: string, quedan: float}>}>
     */
    #[Computed]
    public function productos(): Collection
    {
        if (! $this->colegio) {
            return collect();
        }

        $modelos = Modelo::query()
            ->with(['prenda', 'responsable', 'skus' => fn ($q) => $q->where('activo', true)->with('talla')])
            ->withCount('partes')
            ->where('colegio_id', $this->colegio->id)
            ->where('activo', true)
            ->get();

        $stock = app(InventarioService::class)->stockPorSku($modelos->flatMap->skus->pluck('id'));

        // REV-21: dos productos del mismo tipo en el colegio no se ven iguales.
        $nombres = NombreProducto::paraLista($modelos);

        return $modelos
            ->map(function (Modelo $modelo) use ($stock, $nombres) {
                $tallas = $modelo->skus
                    ->sortBy(fn (Sku $sku) => $sku->talla->orden)
                    ->map(fn (Sku $sku) => [
                        'sku_id' => $sku->id,
                        'talla' => $sku->talla->codigo,
                        'quedan' => $stock[$sku->id] ?? 0.0,
                    ])
                    ->values()
                    ->all();

                return [
                    'id' => $modelo->id,
                    'nombre' => $nombres[$modelo->id],
                    'linea' => $modelo->responsable->codigo,
                    'se_fabrica' => $modelo->esFabricado(),
                    'es_conjunto' => $modelo->partes_count > 0,
                    'total' => array_sum(array_column($tallas, 'quedan')),
                    'tallas' => $tallas,
                ];
            })
            ->sortBy('nombre')
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function producto(): ?array
    {
        return $this->productos->firstWhere('id', $this->modeloId);
    }

    public function irA(string $modo): void
    {
        $this->modo = in_array($modo, ['ver', 'contar', 'llego'], true) ? $modo : 'ver';
        $this->cantidades = [];
    }

    public function elegirColegio(?int $colegioId): void
    {
        $this->colegioId = $colegioId;
        $this->modeloId = null;
        $this->cantidades = [];
    }

    /**
     * Piezas que quedaron sin su par (el pantalón de un exterior del que se
     * vendió solo la chompa), para decidir si conviene confeccionar lo que
     * falta.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function sinSuPar(): Collection
    {
        return $this->colegio ? app(PiezasSueltasService::class)->sinSuPar($this->colegio->id) : collect();
    }

    /**
     * Se confeccionó la pieza que faltaba: entra 1 producto completo con las
     * piezas sueltas de esa talla.
     */
    public function armar(int $enteroSkuId): void
    {
        // Solo un producto de la lista que se está viendo (y de la línea del usuario).
        if (! $this->sinSuPar->contains('entero_sku_id', $enteroSkuId)) {
            return;
        }

        $entero = Sku::query()->with(['modelo.prenda', 'talla'])->findOrFail($enteroSkuId);

        try {
            $resultado = app(PiezasSueltasService::class)->armar($entero, auth()->user());
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $nombre = mb_strtolower($entero->modelo->prenda->nombre);

        Notification::make()
            ->title("Armado 1 {$nombre} talla {$entero->talla->codigo}")
            ->body(collect([
                $resultado['usadas'] ? 'Se usó: '.implode(', ', $resultado['usadas']).'.' : null,
                $resultado['confeccionadas'] ? 'Pieza nueva: '.implode(', ', $resultado['confeccionadas']).' (el tono puede variar).' : null,
            ])->filter()->join(' '))
            ->success()
            ->send();

        unset($this->productos, $this->producto, $this->sinSuPar);
    }

    public function elegirProducto(?int $modeloId): void
    {
        $this->modeloId = $modeloId;
        $this->cantidades = [];
    }

    /**
     * Solo se guardan las tallas que tienen algo escrito: las vacías no se
     * tocan.
     */
    public function guardar(): void
    {
        $producto = $this->producto;

        if (! $producto || ! in_array($this->modo, ['contar', 'llego'], true)) {
            return;
        }

        $escritas = collect($this->cantidades)
            ->map(fn ($valor) => trim((string) $valor))
            ->filter(fn ($valor) => $valor !== '')
            ->only(array_column($producto['tallas'], 'sku_id'));

        if ($escritas->isEmpty()) {
            Notification::make()->title('Escribe la cantidad de al menos una talla.')->warning()->send();

            return;
        }

        if ($escritas->contains(fn ($valor) => ! ctype_digit($valor))) {
            Notification::make()->title('Escribe solo números enteros (0, 1, 2…).')->warning()->send();

            return;
        }

        if ($this->modo === 'llego') {
            $escritas = $escritas->reject(fn ($valor) => (int) $valor === 0);
        }

        $servicio = app(InventarioService::class);
        $user = auth()->user();
        $skus = Sku::query()->with('modelo')->whereIn('id', $escritas->keys())->get()->keyBy('id');
        $registrados = 0;

        try {
            DB::transaction(function () use ($escritas, $skus, $servicio, $user, &$registrados) {
                foreach ($escritas as $skuId => $valor) {
                    $movimiento = $this->modo === 'contar'
                        ? $servicio->registrarConteo($skus[$skuId], (float) $valor, $user)
                        : $servicio->registrarIngreso($skus[$skuId], (float) $valor, $user);

                    $registrados += $movimiento ? 1 : 0;
                }
            });
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()
            ->title($this->modo === 'contar'
                ? ($registrados ? "Conteo guardado: {$registrados} talla(s) corregidas." : 'Conteo guardado: todo coincidía.')
                : 'Guardado lo que llegó de '.mb_strtolower($producto['nombre']).'.')
            ->success()
            ->send();

        $this->cantidades = [];
        unset($this->productos, $this->producto);
    }
}
