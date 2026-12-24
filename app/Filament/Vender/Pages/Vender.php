<?php

/*
 * Archivo: app/Filament/Vender/Pages/Vender.php
 *
 * Pantalla de venta del POS (/vender), para celular.
 * Qué hace:
 *  - Vender: colegio → producto → talla y queda en la lista; en el interior
 *    pide antes la talla de las medias; "Vender solo una parte" del exterior;
 *    cambiar el precio que se cobra; total y reparto RM/GL; Cobrar.
 *  - "No había": anota demanda no atendida con un toque.
 *  - Ventas de hoy: lista con anular (con motivo).
 *  - Cambio de talla: elige producto, talla que devuelve y que lleva.
 * La lista vive en el navegador (sesión): solo se confía en producto, talla,
 * cantidad y precio cobrado; el precio de la hoja y el reparto los calcula
 * VentaService.
 */

namespace App\Filament\Vender\Pages;

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Ventas\Enums\EstadoVenta;
use App\Domain\Ventas\Enums\TipoLineaVenta;
use App\Domain\Ventas\Models\Venta;
use App\Domain\Ventas\Models\VentaLinea;
use App\Domain\Ventas\Services\CajaService;
use App\Domain\Ventas\Services\CambioTallaService;
use App\Domain\Ventas\Services\CatalogoVentaService;
use App\Domain\Ventas\Services\DemandaService;
use App\Domain\Ventas\Services\VentaService;
use App\Support\AlcanceResponsable;
use App\Support\Centavos;
use App\Support\Formato;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Enums\Width;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Session;

/**
 * La pantalla del vendedor: colegio → producto → talla y queda en la lista.
 * Cada producto puede cambiar de precio (rebaja o aumento). Al cobrar dice
 * el total y cuánto va a RM y cuánto a GL. Todo con botones grandes para el
 * celular y con las palabras de la familia.
 *
 * La lista vive en el navegador, así que solo se confía en lo que elige el
 * vendedor (producto, talla, cantidad y precio que cobra): el precio de la
 * hoja y el reparto RM/GL los calcula siempre VentaService.
 */
class Vender extends Page
{
    protected string $view = 'filament.vender.pages.vender';

    protected static ?string $title = 'Vender';

    protected Width|string|null $maxContentWidth = Width::ThreeExtraLarge;

    /** vender | hoy | cambio */
    public string $pestana = 'vender';

    // En sesión: si el celular recarga la página, no se pierde la lista.
    #[Session]
    public ?int $colegioId = null;

    public ?string $clave = null;

    /** Talla elegida para las piezas que van aparte en un conjunto (modelo_id => talla_id). */
    public array $aparte = [];

    public bool $noHabia = false;

    /** Vender solo una parte del producto (la chompa del exterior): índice de la parte elegida. */
    public bool $soloUnaParte = false;

    public ?int $parte = null;

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Session]
    public array $lista = [];

    public ?string $cambioClave = null;

    public ?int $cambioDevuelve = null;

    public ?int $cambioLleva = null;

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public function getHeading(): string
    {
        return '';
    }

    #[Computed]
    public function colegios(): Collection
    {
        return app(CatalogoVentaService::class)->colegios();
    }

    #[Computed]
    public function colegio(): ?Colegio
    {
        return $this->colegioId ? $this->colegios->firstWhere('id', $this->colegioId) : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function productos(): array
    {
        return $this->colegio ? app(CatalogoVentaService::class)->productos($this->colegio) : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function producto(): ?array
    {
        return collect($this->productos)->firstWhere('clave', $this->clave);
    }

    /**
     * Total y cuánto va a cada línea, calculado igual que al cobrar.
     *
     * @return array{total: ?string, lineas: array<string, string>, error: ?string}
     */
    #[Computed]
    public function cuenta(): array
    {
        if ($this->lista === []) {
            return ['total' => '0.00', 'lineas' => [], 'error' => null];
        }

        try {
            $cotizacion = app(VentaService::class)->cotizar($this->items());
        } catch (InvalidArgumentException $e) {
            return ['total' => null, 'lineas' => [], 'error' => $e->getMessage()];
        }

        return [
            'total' => $cotizacion['total'],
            'lineas' => $this->porLinea($cotizacion['por_responsable']),
            'error' => null,
        ];
    }

    /**
     * Las ventas de hoy listas para mostrar (sin consultas por venta).
     *
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function ventasHoy(): array
    {
        $ventas = AlcanceResponsable::ignorar(fn () => Venta::query()
            ->whereDate('fecha_hecho', Carbon::today())
            ->with(['user', 'lineas.sku.modelo.prenda', 'lineas.sku.modelo.colegio', 'lineas.sku.talla', 'lineas.kit'])
            ->latest('id')
            ->get());

        return $ventas->map(fn (Venta $venta) => [
            'id' => $venta->id,
            'hora' => $venta->created_at->format('H:i'),
            'vendedor' => $venta->user->name,
            'anulada' => $venta->estado === EstadoVenta::ANULADA,
            'motivo' => $venta->motivo_anulacion,
            'total' => $venta->total,
            'reparto' => $this->repartoTexto($venta),
            'detalle' => $this->detalleVenta($venta),
        ])->all();
    }

    /**
     * Lo vendido hoy por cada línea (RM, GL), con los cambios de talla.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function vendidoHoy(): array
    {
        $cajas = app(CajaService::class);
        $caja = $cajas->abiertaDeHoy();

        return $caja
            ? $cajas->resumen($caja)->sortBy('responsable_id')->mapWithKeys(fn ($fila) => [$fila['responsable'] => $fila['vendido']])->all()
            : [];
    }

    public function irA(string $pestana): void
    {
        $this->pestana = in_array($pestana, ['vender', 'hoy', 'cambio'], true) ? $pestana : 'vender';
        $this->noHabia = false;
    }

    public function elegirColegio(?int $colegioId): void
    {
        $this->colegioId = $colegioId;
        $this->clave = null;
        $this->cambioClave = null;
        $this->cambioDevuelve = null;
        $this->cambioLleva = null;
        $this->aparte = [];
        $this->noHabia = false;
        $this->soloUnaParte = false;
        $this->parte = null;
    }

    public function elegirProducto(?string $clave): void
    {
        $this->clave = $clave;
        $this->aparte = [];
        $this->soloUnaParte = false;
        $this->parte = null;
    }

    public function alternarSoloUnaParte(): void
    {
        $this->soloUnaParte = ! $this->soloUnaParte;
        $this->parte = null;
        $this->noHabia = false;
    }

    public function elegirParte(int $indice): void
    {
        $this->parte = isset($this->producto['partes'][$indice]) ? $indice : null;
    }

    public function elegirAparte(int $modeloId, int $tallaId): void
    {
        $this->aparte[$modeloId] = $tallaId;
    }

    public function alternarNoHabia(): void
    {
        $this->noHabia = ! $this->noHabia;
        $this->soloUnaParte = false;
        $this->parte = null;
    }

    public function tocarTalla(int $tallaId): void
    {
        $producto = $this->producto;
        $talla = collect($producto['tallas'] ?? [])->firstWhere('talla_id', $tallaId);

        if (! $producto || ! $talla) {
            return;
        }

        if ($this->noHabia) {
            $this->anotarNoHabia($producto, $talla);

            return;
        }

        if ($talla['precio'] === null) {
            Notification::make()->title("{$producto['nombre']} talla {$talla['talla']} no tiene precio. Avisa al administrador.")->warning()->send();

            return;
        }

        if ($this->soloUnaParte || ($producto['entero_por_talla'] && $talla['quedan'] <= 0)) {
            $this->agregarParte($producto, $talla);

            return;
        }

        $faltan = collect($producto['aparte'])->reject(fn ($pieza) => isset($this->aparte[$pieza['modelo_id']]));
        if ($faltan->isNotEmpty()) {
            Notification::make()->title('Elige primero la talla de '.mb_strtolower($faltan->pluck('nombre')->join(' y ')).'.')->warning()->send();

            return;
        }

        $tallasAparte = collect($producto['aparte'])
            ->mapWithKeys(fn ($pieza) => [$pieza['modelo_id'] => $this->aparte[$pieza['modelo_id']]])
            ->all();

        $item = [
            'clave' => $producto['clave'],
            'nombre' => $producto['nombre'],
            'colegio' => $this->colegio->nombre,
            'talla' => $talla['talla'],
            'talla_id' => $tallaId,
            'sku_id' => $talla['sku_id'],
            'kit_id' => $producto['es_conjunto'] ? (int) substr($producto['clave'], 1) : null,
            'tallas' => $tallasAparte,
            'detalle' => collect($producto['aparte'])
                ->map(fn ($pieza) => mb_strtolower($pieza['nombre']).' '.collect($pieza['tallas'])->firstWhere('talla_id', $tallasAparte[$pieza['modelo_id']])['talla'])
                ->join(', '),
            'cantidad' => 1,
        ];

        try {
            // Precio de la hoja para esta talla (y estas medias): solo para mostrarlo.
            $precioHoja = app(VentaService::class)->cotizar([$this->aItem($item + ['precio' => null])])['total'];
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $item['precio_hoja'] = $precioHoja;
        $item['precio'] = Formato::dinero($precioHoja);

        $this->agregarALista($item);
    }

    /**
     * Una parte sola (la chompa de un exterior 34): sale el exterior y lo
     * demás queda suelto. Pasa al elegirla con "Vender solo una parte", o al
     * pedir una parte de la que no hay piezas sueltas.
     *
     * @param  array<string, mixed>  $producto
     * @param  array<string, mixed>  $talla
     */
    private function agregarParte(array $producto, array $talla): void
    {
        if ($this->soloUnaParte) {
            $parte = $producto['partes'][$this->parte] ?? null;

            if (! $parte) {
                Notification::make()->title('Elige primero qué parte se lleva.')->warning()->send();

                return;
            }

            $nombre = $parte['nombre'];
            $skuParte = $parte['sku_por_talla'][$talla['talla_id']] ?? null;
            $skuEntero = $talla['sku_id'];
            $de = mb_strtolower($producto['nombre']);
        } else {
            $nombre = $producto['nombre'];
            $skuParte = $talla['sku_id'];
            $skuEntero = $producto['entero_por_talla'][$talla['talla_id']] ?? null;
            $de = null;
        }

        if (! $skuParte || ! $skuEntero) {
            Notification::make()->title("{$nombre} no tiene la talla {$talla['talla']}. Avisa al administrador.")->warning()->send();

            return;
        }

        $item = [
            'clave' => 'p'.$skuParte,
            'nombre' => $nombre,
            'colegio' => $this->colegio->nombre,
            'talla' => $talla['talla'],
            'talla_id' => $talla['talla_id'],
            'sku_id' => $skuParte,
            'desarmar_sku_id' => $skuEntero,
            'kit_id' => null,
            'tallas' => [],
            'detalle' => 'sale de un '.($de ?? 'producto completo').'; lo demás queda suelto',
            'cantidad' => 1,
        ];

        try {
            $precioHoja = app(VentaService::class)->cotizar([$this->aItem($item + ['precio' => null])])['total'];
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $item['precio_hoja'] = $precioHoja;
        $item['precio'] = Formato::dinero($precioHoja);
        $this->soloUnaParte = false;
        $this->parte = null;

        $this->agregarALista($item);
    }

    /**
     * Si ya está en la lista al mismo precio, suma uno; si no, lo agrega.
     *
     * @param  array<string, mixed>  $item
     */
    private function agregarALista(array $item): void
    {
        foreach ($this->lista as $i => $existente) {
            if ($existente['clave'] === $item['clave'] && $existente['talla_id'] === $item['talla_id'] && $existente['tallas'] == $item['tallas']
                && Formato::leerNumero($existente['precio']) == $item['precio_hoja']) {
                $this->lista[$i]['cantidad']++;
                $this->avisoAgregado($item);

                return;
            }
        }

        $this->lista[] = $item;
        $this->avisoAgregado($item);
    }

    public function sumar(int $i): void
    {
        if (isset($this->lista[$i])) {
            $this->lista[$i]['cantidad']++;
        }
    }

    public function restar(int $i): void
    {
        if (! isset($this->lista[$i])) {
            return;
        }

        if ($this->lista[$i]['cantidad'] <= 1) {
            $this->quitar($i);

            return;
        }

        $this->lista[$i]['cantidad']--;
    }

    public function quitar(int $i): void
    {
        unset($this->lista[$i]);
        $this->lista = array_values($this->lista);
    }

    public function devolverPrecio(int $i): void
    {
        if (isset($this->lista[$i])) {
            $this->lista[$i]['precio'] = Formato::dinero($this->lista[$i]['precio_hoja']);
        }
    }

    /**
     * El vendedor escribe el precio que cobra por unidad (12,50 o 12.50).
     */
    public function updatedLista(mixed $valor, string $ruta): void
    {
        [$i, $campo] = array_pad(explode('.', $ruta), 2, null);

        if ($campo !== 'precio' || ! isset($this->lista[$i])) {
            return;
        }

        $numero = Formato::leerNumero($valor);

        if ($numero === null || (float) $numero < 0) {
            Notification::make()->title('Escribe el precio con números, por ejemplo 12,50.')->warning()->send();
            $this->devolverPrecio((int) $i);

            return;
        }

        $this->lista[$i]['precio'] = Formato::dinero($numero);
    }

    public function vaciar(): void
    {
        $this->lista = [];
    }

    public function cobrar(): void
    {
        if ($this->lista === []) {
            return;
        }

        $user = auth()->user();

        try {
            app(CajaService::class)->asegurarDeHoy($user);
            $venta = app(VentaService::class)->confirmar($this->items(), $user);
        } catch (InvalidArgumentException $e) {
            Notification::make()->title('No se pudo registrar la venta')->body($e->getMessage())->danger()->persistent()->send();

            return;
        }

        Notification::make()
            ->title('Venta registrada: $'.Formato::dinero($venta->total))
            ->body($this->repartoTexto($venta->load('lineas')))
            ->success()
            ->send();

        $this->lista = [];
        $this->clave = null;
        $this->aparte = [];
        unset($this->productos, $this->producto, $this->ventasHoy, $this->vendidoHoy);
    }

    public function anularAction(): Action
    {
        return Action::make('anular')
            ->label('Anular')
            ->color('danger')
            ->size('sm')
            ->link()
            ->requiresConfirmation()
            ->modalHeading('¿Anular esta venta?')
            ->modalDescription('Los productos vuelven al inventario y el dinero deja de contarse en el día.')
            ->modalSubmitActionLabel('Sí, anular')
            ->schema([
                Textarea::make('motivo')
                    ->label('¿Por qué se anula?')
                    ->placeholder('Ej.: se registró dos veces')
                    ->required()
                    ->maxLength(255)
                    ->rows(2),
            ])
            ->action(function (array $data, array $arguments): void {
                $venta = AlcanceResponsable::ignorar(fn () => Venta::query()->find($arguments['venta'] ?? null));

                if (! $venta) {
                    return;
                }

                try {
                    app(VentaService::class)->anular($venta, auth()->user(), $data['motivo']);
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Venta anulada')->success()->send();
                unset($this->ventasHoy, $this->vendidoHoy, $this->productos, $this->producto);
            });
    }

    // --- Cambio de talla -------------------------------------------------

    /**
     * Solo productos sueltos: en un conjunto se cambia la pieza que no quedó.
     *
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function productosCambio(): array
    {
        return collect($this->productos)->reject(fn ($p) => $p['es_conjunto'])->values()->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function productoCambio(): ?array
    {
        return collect($this->productosCambio)->firstWhere('clave', $this->cambioClave);
    }

    public function elegirProductoCambio(?string $clave): void
    {
        $this->cambioClave = $clave;
        $this->cambioDevuelve = null;
        $this->cambioLleva = null;
    }

    public function elegirDevuelve(int $skuId): void
    {
        $this->cambioDevuelve = $skuId;
        $this->cambioLleva = $this->cambioLleva === $skuId ? null : $this->cambioLleva;
    }

    public function elegirLleva(int $skuId): void
    {
        $this->cambioLleva = $skuId === $this->cambioDevuelve ? null : $skuId;
    }

    /**
     * Cuánto se cobra: la diferencia si la talla nueva es más cara; si es
     * más barata no se devuelve nada.
     */
    #[Computed]
    public function diferenciaCambio(): ?string
    {
        $tallas = collect($this->productoCambio['tallas'] ?? []);
        $devuelve = $tallas->firstWhere('sku_id', $this->cambioDevuelve);
        $lleva = $tallas->firstWhere('sku_id', $this->cambioLleva);

        if (! $devuelve || ! $lleva) {
            return null;
        }

        return Centavos::aDecimal(max(0, Centavos::desde($lleva['precio'] ?? 0) - Centavos::desde($devuelve['precio'] ?? 0)));
    }

    public function registrarCambio(): void
    {
        // Solo tallas del producto elegido en pantalla, no cualquier id que llegue.
        $tallasDelProducto = collect($this->productoCambio['tallas'] ?? [])->pluck('sku_id');

        if (! $tallasDelProducto->contains($this->cambioDevuelve) || ! $tallasDelProducto->contains($this->cambioLleva)) {
            Notification::make()->title('Elige la talla que devuelve y la que se lleva.')->warning()->send();

            return;
        }

        $skus = AlcanceResponsable::ignorar(fn () => Sku::query()->with('modelo')->whereIn('id', [$this->cambioDevuelve, $this->cambioLleva])->get()->keyBy('id'));
        $user = auth()->user();

        try {
            app(CajaService::class)->asegurarDeHoy($user);
            $cambio = app(CambioTallaService::class)->registrar($skus[$this->cambioDevuelve], $skus[$this->cambioLleva], $user);
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()
            ->title('Cambio registrado')
            ->body(Centavos::desde($cambio->diferencia_cobrada) > 0 ? 'Cobra $'.Formato::dinero($cambio->diferencia_cobrada).'.' : 'No hay que cobrar nada.')
            ->success()
            ->send();

        $this->cambioClave = null;
        $this->cambioDevuelve = null;
        $this->cambioLleva = null;
        unset($this->productos, $this->productosCambio, $this->productoCambio, $this->diferenciaCambio, $this->vendidoHoy);
    }

    // --- Apoyo -----------------------------------------------------------

    /**
     * La lista en el formato de VentaService. Se envía el precio que cobra
     * el vendedor; el descuento lo calcula el servicio contra la hoja.
     *
     * @return array<int, array<string, mixed>>
     */
    private function items(): array
    {
        return array_map(fn (array $item) => $this->aItem($item), $this->lista);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function aItem(array $item): array
    {
        $base = ['cantidad' => (int) $item['cantidad']];

        if (($precio = $item['precio'] ?? null) !== null) {
            $base['precio'] = Formato::leerNumero($precio) ?? throw new InvalidArgumentException('Escribe el precio con números, por ejemplo 12,50.');
        }

        if (! empty($item['desarmar_sku_id'])) {
            $base['desarmar_sku_id'] = (int) $item['desarmar_sku_id'];
        }

        return $item['kit_id']
            ? $base + ['kit_id' => (int) $item['kit_id'], 'talla_id' => (int) $item['talla_id'], 'tallas' => array_map('intval', (array) $item['tallas'])]
            : $base + ['sku_id' => (int) $item['sku_id']];
    }

    /**
     * "Exterior talla 34" o "Interior talla 36 (medias 6-8)": cómo se
     * nombra cada cosa vendida en la lista de ventas de hoy.
     *
     * @return array<int, array{texto: string, colegio: string, total: string}>
     */
    private function detalleVenta(Venta $venta): array
    {
        $hijos = $venta->lineas->groupBy('parent_id');

        return $venta->lineas
            ->whereIn('tipo', [TipoLineaVenta::PIEZA, TipoLineaVenta::CONJUNTO])
            ->map(function (VentaLinea $linea) use ($hijos) {
                $cantidad = (int) $linea->cantidad;
                $prefijo = $cantidad > 1 ? "{$cantidad} × " : '';

                if ($linea->tipo === TipoLineaVenta::PIEZA) {
                    return [
                        'texto' => "{$prefijo}{$linea->sku->modelo->prenda->nombre} talla {$linea->sku->talla->codigo}",
                        'colegio' => $linea->sku->modelo->colegio->nombre,
                        'total' => $linea->total,
                    ];
                }

                $piezas = $hijos[$linea->id] ?? collect();
                $propias = $piezas->where('responsable_id', $linea->responsable_id);
                $talla = ($propias->isNotEmpty() ? $propias : $piezas)->map(fn ($p) => $p->sku->talla)->sortByDesc('orden')->first();
                $otras = $piezas->filter(fn ($p) => $p->sku->talla_id !== $talla?->id)
                    ->map(fn ($p) => mb_strtolower($p->sku->modelo->prenda->nombre).' '.$p->sku->talla->codigo)
                    ->join(', ');
                $colegio = $piezas->first()?->sku->modelo->colegio;
                $nombre = trim(str_ireplace($colegio?->nombre ?? '', '', $linea->kit->nombre));

                return [
                    'texto' => "{$prefijo}{$nombre} talla {$talla?->codigo}".($otras ? " ({$otras})" : ''),
                    'colegio' => $colegio?->nombre ?? '',
                    'total' => $linea->total,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * "RM $30,00 · GL $1,50" con las líneas ya cargadas de la venta.
     */
    private function repartoTexto(Venta $venta): string
    {
        $porResponsable = $venta->lineas
            ->whereIn('tipo', [TipoLineaVenta::PIEZA, TipoLineaVenta::COMPONENTE])
            ->groupBy('responsable_id')
            ->map(fn ($lineas) => Centavos::aDecimal($lineas->sum(fn (VentaLinea $l) => Centavos::desde($l->total))))
            ->all();

        return collect($this->porLinea($porResponsable))
            ->map(fn (string $monto, string $linea) => "{$linea} $".Formato::dinero($monto))
            ->join(' · ');
    }

    /**
     * responsable_id => monto  →  "RM" => monto (en el orden de las líneas).
     *
     * @param  array<int, string>  $montos
     * @return array<string, string>
     */
    private function porLinea(array $montos): array
    {
        $codigos = once(fn () => AlcanceResponsable::ignorar(fn () => Responsable::query()->orderBy('id')->pluck('codigo', 'id')));

        return $codigos
            ->filter(fn (string $codigo, int $id) => isset($montos[$id]))
            ->mapWithKeys(fn (string $codigo, int $id) => [$codigo => $montos[$id]])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $producto
     * @param  array<string, mixed>  $talla
     */
    private function anotarNoHabia(array $producto, array $talla): void
    {
        $user = auth()->user();
        $demandas = app(DemandaService::class);

        if ($producto['es_conjunto']) {
            // Un interior que no había = faltaban sus piezas en esa talla.
            $kit = AlcanceResponsable::ignorar(fn () => Kit::query()->with('componentes.modelo')->find((int) substr($producto['clave'], 1)));
            $aparte = collect($producto['aparte'])->pluck('modelo_id')->all();

            $kit->componentes
                ->reject(fn ($c) => in_array($c->modelo_id, $aparte, true))
                ->each(fn ($c) => $demandas->registrar($c->modelo, $talla['talla_id'], $user, nota: "Pedían {$producto['nombre']}"));
        } else {
            $modelo = AlcanceResponsable::ignorar(fn () => Modelo::query()->find((int) substr($producto['clave'], 1)));
            $demandas->registrar($modelo, $talla['talla_id'], $user);
        }

        $this->noHabia = false;

        Notification::make()
            ->title("Anotado: pidieron {$producto['nombre']} talla {$talla['talla']} y no había.")
            ->success()
            ->send();
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function avisoAgregado(array $item): void
    {
        Notification::make()->title("{$item['nombre']} talla {$item['talla']} agregado")->success()->duration(1500)->send();
    }
}
