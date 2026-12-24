<?php

/*
 * Archivo: app/Filament/Resources/Modelos/Tables/ModelosTable.php
 *
 * Tabla de Productos y sus acciones.
 * Qué hace: lista productos (también los conjuntos en una funda), filtros por
 * colegio, línea y fabricado/comprado (recordados en la sesión), y acciones:
 *  - Precios: precio nuevo por talla (o el mismo para todas) con vigencia.
 *  - Conteo inicial: cantidad por talla, una sola vez por talla.
 *  - Crear tallas que falten.
 * Corregido BUG-01 (2026-12-22): los exteriores también aparecen en
 * Productos, marcados "Conjunto en una funda".
 * BUG-11 (2026-12-22): columna "Precio" (cuántas tallas no tienen precio) y
 * filtro "Solo los que les falta precio".
 */

namespace App\Filament\Resources\Modelos\Tables;

use App\Domain\Catalogo\Enums\TipoAbastecimiento;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Sku;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Domain\Catalogo\Services\SkuGeneratorService;
use App\Domain\Inventario\Enums\Ubicacion;
use App\Domain\Inventario\Services\InventarioService;
use App\Filament\Actions\AvisarSiFalla;
use App\Filament\Resources\Modelos\Schemas\ModeloForm;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ModelosTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Los conjuntos en una funda (exterior) también se ven aquí, marcados,
            // porque es donde la familia los busca (BUG-01). Se arman en Conjuntos.
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount(['partes', 'skus as tallas_sin_precio' => fn (Builder $skus) => self::sinPrecioVigente($skus)]))
            ->columns([
                TextColumn::make('prenda.nombre')
                    ->label('Producto')
                    ->weight('bold')
                    ->description(fn (Modelo $record) => $record->partes_count > 0 ? 'Conjunto en una funda' : null)
                    ->searchable(),
                TextColumn::make('tallas_sin_precio')
                    ->label('Precio')
                    ->badge()
                    ->color('warning')
                    ->formatStateUsing(fn (int $state) => $state === 1 ? 'Falta 1 precio' : "Faltan {$state} precios")
                    ->placeholder('Completo')
                    ->state(fn (Modelo $record) => $record->tallas_sin_precio ?: null),
                TextColumn::make('colegio.nombre')
                    ->label('Colegio')
                    ->searchable(),
                TextColumn::make('tipo_abastecimiento')
                    ->label('Se fabrica o se compra')
                    ->badge(),
                TextColumn::make('codigo')
                    ->label('Código')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('genero')
                    ->label('Género')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('color')
                    ->label('Color')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('responsable.codigo')
                    ->label('Línea')
                    ->badge(),
                IconColumn::make('activo')
                    ->label('Activo')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('colegio_id')
                    ->label('Colegio')
                    ->relationship('colegio', 'nombre', fn ($query) => $query->orderBy('nombre'))
                    ->searchable()
                    ->preload(),
                SelectFilter::make('responsable_id')
                    ->label('Línea')
                    ->options(fn () => Responsable::query()->pluck('codigo', 'id')),
                SelectFilter::make('tipo_abastecimiento')
                    ->label('Se fabrica o se compra')
                    ->options(TipoAbastecimiento::class),
                Filter::make('falta_precio')
                    ->label('Solo los que les falta precio')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereHas('skus', fn (Builder $skus) => self::sinPrecioVigente($skus))),
            ])
            // A la vista y recordados: casi siempre se trabaja un colegio a la vez.
            ->filtersLayout(FiltersLayout::AboveContent)
            ->persistFiltersInSession()
            ->recordActions([
                self::accionPrecios(),
                self::accionConteoInicial(),
                self::accionGenerarSkus(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Tallas que se siguen vendiendo y no tienen precio vigente hoy (BUG-11):
     * en la pantalla de venta salen como "no tiene precio". Los precios se
     * miran sin el filtro de línea: el que importa es el que ve el vendedor.
     */
    public static function sinPrecioVigente(Builder $skus): Builder
    {
        $hoy = now()->toDateString();

        return $skus->where('skus.activo', true)
            ->whereDoesntHave('preciosVenta', fn (Builder $precio) => $precio
                ->withoutGlobalScope('responsable')
                ->whereNull('talla_id')
                ->whereDate('vigente_desde', '<=', $hoy)
                ->where(fn (Builder $q) => $q->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $hoy)));
    }

    /**
     * @return Collection<int, Sku>
     */
    private static function skusOrdenados(Modelo $modelo): Collection
    {
        return $modelo->skus()->with('talla')->get()->sortBy('talla.orden')->values();
    }

    public static function accionPrecios(): Action
    {
        return Action::make('precios')
            ->label('Precios')
            ->icon('heroicon-o-currency-dollar')
            ->modalHeading(fn (Modelo $record) => "Precios de {$record->prenda->nombre} {$record->colegio->nombre}")
            ->modalDescription('Si te equivocaste en un precio que pusiste hoy, escríbelo otra vez aquí: se corrige.')
            ->modalSubmitActionLabel('Guardar precios')
            ->fillForm(fn (Modelo $record) => [
                'responsable_id' => $record->responsable_id,
                'incluye_iva' => true,
                'vigente_desde' => now()->toDateString(),
                'filas' => self::skusOrdenados($record)->map(fn (Sku $sku) => [
                    'sku_id' => $sku->id,
                    'talla' => $sku->talla->codigo,
                    'actual' => app(PrecioVentaService::class)->vigente($sku)?->precio,
                    'nuevo' => null,
                ])->all(),
            ])
            ->schema([
                TextInput::make('precio_todas')
                    ->label('Mismo precio para todas (opcional)')
                    ->numeric()
                    ->prefix('$')
                    ->live(onBlur: true)
                    ->dehydrated(false)
                    ->helperText('Llena todas las tallas; luego cambia las que tengan otro precio.')
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        $filas = $get('filas') ?? [];
                        foreach (array_keys($filas) as $clave) {
                            $filas[$clave]['nuevo'] = $state;
                        }
                        $set('filas', $filas);
                    }),
                Repeater::make('filas')
                    ->label('Tallas')
                    ->schema([
                        Hidden::make('sku_id'),
                        TextInput::make('talla')->label('Talla')->disabled(),
                        TextInput::make('actual')->label('Precio actual')->prefix('$')->placeholder('Sin precio')->disabled(),
                        TextInput::make('nuevo')->label('Precio nuevo')->numeric()->minValue(0.01)->prefix('$'),
                    ])
                    ->columns(3)
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false),
                Toggle::make('incluye_iva')->label('Incluye IVA'),
                DatePicker::make('vigente_desde')->label('Vigente desde')->required(),
                Select::make('responsable_id')
                    ->label('Línea')
                    ->options(fn () => Responsable::query()->pluck('codigo', 'id'))
                    ->required(),
            ])
            ->action(function (array $data, Modelo $record, Action $action) {
                $filas = collect($data['filas'] ?? [])->filter(fn (array $fila) => filled($fila['nuevo'] ?? null));

                if ($filas->isEmpty()) {
                    Notification::make()->title('No escribiste ningún precio nuevo')->warning()->send();
                    $action->halt();
                }

                try {
                    DB::transaction(function () use ($filas, $data, $record) {
                        $servicio = app(PrecioVentaService::class);
                        $desde = Carbon::parse($data['vigente_desde']);
                        $responsable = Responsable::query()->findOrFail($data['responsable_id']);

                        foreach ($filas as $fila) {
                            $sku = $record->skus()->findOrFail($fila['sku_id']);
                            // Si ya se le puso precio hoy, este lo corrige (no hay que borrar talla por talla).
                            $servicio->registrar($sku, (float) $fila['nuevo'], (bool) $data['incluye_iva'], $desde, $responsable, reemplazarErrorDeHoy: true);
                        }
                    });
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title('No se guardó ningún precio')->body($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title("{$filas->count()} precio(s) registrado(s)")->success()->send();
            });
    }

    public static function accionConteoInicial(): Action
    {
        return Action::make('conteoInicial')
            ->label('Conteo inicial')
            ->icon('heroicon-o-clipboard-document-check')
            ->modalHeading(fn (Modelo $record) => "Conteo inicial de {$record->prenda->nombre} {$record->colegio->nombre}")
            ->modalSubmitActionLabel('Guardar conteo')
            ->fillForm(function (Modelo $record) {
                $inventario = app(InventarioService::class);

                return [
                    'fecha_conteo' => now()->toDateString(),
                    'ubicacion' => Ubicacion::LOCAL->value,
                    'filas' => self::skusOrdenados($record)->map(fn (Sku $sku) => [
                        'sku_id' => $sku->id,
                        'talla' => $sku->talla->codigo,
                        'ya_contado' => $inventario->tieneInventarioInicial($sku),
                        'cantidad' => null,
                    ])->all(),
                ];
            })
            ->schema([
                DatePicker::make('fecha_conteo')->label('Fecha del conteo')->required(),
                Select::make('ubicacion')->label('Ubicación')->options(Ubicacion::class)->required(),
                TextInput::make('contado_por')->label('Contado por'),
                Repeater::make('filas')
                    ->label('Cantidad por talla')
                    ->schema([
                        Hidden::make('sku_id'),
                        Hidden::make('ya_contado'),
                        TextInput::make('talla')->label('Talla')->disabled(),
                        TextInput::make('cantidad')
                            ->label('Cantidad')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->disabled(fn (Get $get) => (bool) $get('ya_contado'))
                            ->placeholder(fn (Get $get) => $get('ya_contado') ? 'Ya contado: usa Ajuste' : null),
                    ])
                    ->columns(2)
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false),
            ])
            ->action(function (array $data, Modelo $record, Action $action) {
                $filas = collect($data['filas'] ?? [])->filter(fn (array $fila) => (float) ($fila['cantidad'] ?? 0) > 0);

                if ($filas->isEmpty()) {
                    Notification::make()->title('No escribiste ninguna cantidad')->warning()->send();
                    $action->halt();
                }

                $ubicacion = $data['ubicacion'] instanceof Ubicacion ? $data['ubicacion']->value : $data['ubicacion'];
                $nota = filled($data['contado_por'] ?? null) ? "Contado por: {$data['contado_por']}" : null;

                try {
                    DB::transaction(function () use ($filas, $data, $record, $ubicacion, $nota) {
                        $inventario = app(InventarioService::class);
                        $fecha = Carbon::parse($data['fecha_conteo']);

                        foreach ($filas as $fila) {
                            // REV-02: el stock queda igual a lo contado aunque ya hubiera ventas.
                            $inventario->registrarConteoInicial(
                                sku: $record->skus()->findOrFail($fila['sku_id']),
                                contado: (float) $fila['cantidad'],
                                user: auth()->user(),
                                fecha: $fecha,
                                ubicacion: $ubicacion,
                                nota: $nota,
                            );
                        }
                    });
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title('No se guardó el conteo')->body($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title("Conteo inicial registrado en {$filas->count()} talla(s)")->success()->send();
            });
    }

    private static function accionGenerarSkus(): Action
    {
        return Action::make('generarSkus')
            ->label('Crear tallas que falten')
            ->icon('heroicon-o-squares-plus')
            ->schema([
                Select::make('talla_desde_id')
                    ->label('Talla desde')
                    ->options(fn () => Talla::query()->orderBy('orden')->pluck('codigo', 'id'))
                    ->required(),
                Select::make('talla_hasta_id')
                    ->label('Talla hasta')
                    ->options(fn () => Talla::query()->orderBy('orden')->pluck('codigo', 'id'))
                    ->required(),
                ModeloForm::campoDeCuantoEnCuanto()
                    ->default(fn (Modelo $record) => $record->talla_paso),
            ])
            ->action(function (array $data, Modelo $record, Action $action) {
                $tallaDesde = Talla::query()->findOrFail($data['talla_desde_id']);
                $tallaHasta = Talla::query()->findOrFail($data['talla_hasta_id']);
                $paso = filled($data['talla_paso'] ?? null) ? (int) $data['talla_paso'] : null;

                $skus = AvisarSiFalla::en($action, fn () => app(SkuGeneratorService::class)->generarParaModelo($record, $tallaDesde, $tallaHasta, $paso));

                Notification::make()
                    ->title("El producto tiene {$skus->count()} talla(s)")
                    ->success()
                    ->send();
            });
    }
}
