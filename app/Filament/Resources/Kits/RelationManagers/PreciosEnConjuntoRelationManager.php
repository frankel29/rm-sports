<?php

/*
 * Archivo: app/Filament/Resources/Kits/RelationManagers/PreciosEnConjuntoRelationManager.php
 *
 * Pestaña "Precio de cada pieza dentro del conjunto".
 * Qué hace: muestra cada pieza con su línea y el precio fijo que cobra dentro
 * del conjunto (ej. medias GL a $1,50 en el interior RM); "Fijar precio"
 * registra uno nuevo con vigencia (PrecioVentaService), a nombre de la línea
 * dueña del conjunto.
 */

namespace App\Filament\Resources\Kits\RelationManagers;

use App\Domain\Catalogo\Models\KitComponente;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\PrecioVenta;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Filament\Actions\AvisarSiFalla;
use App\Filament\Actions\BorrarErrorDeHoy;
use App\Support\Formato;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lo que cobra cada pieza cuando se vende dentro del conjunto. Se usa para
 * las piezas de la otra línea (ej. medias de GL a $1,50 dentro del interior
 * de RM). Las piezas sin precio aquí cobran su precio suelto si son de la
 * otra línea, o se reparten el resto del precio del conjunto si son de la
 * línea dueña.
 */
class PreciosEnConjuntoRelationManager extends RelationManager
{
    protected static string $relationship = 'componentes';

    protected static ?string $title = 'Precio de cada pieza dentro del conjunto';

    public function table(Table $table): Table
    {
        $precios = app(PrecioVentaService::class);

        return $table
            // Las piezas de la otra línea también se ven y se les fija precio (REV-04):
            // el administrador RM pone lo que cobra GL por las medias del interior.
            ->modifyQueryUsing(fn ($query) => $query->with(['modelo' => fn ($q) => $q->withoutGlobalScopes()->with(['prenda', 'responsable'])]))
            ->columns([
                // La pieza puede ser de la otra línea (medias GL): se lee sin el filtro
                // de línea, porque la tabla no usa la relación ya cargada.
                TextColumn::make('pieza')
                    ->label('Pieza')
                    ->state(fn (KitComponente $record) => $this->pieza($record)?->prenda?->nombre),
                TextColumn::make('linea')
                    ->label('Línea')
                    ->badge()
                    ->state(fn (KitComponente $record) => $this->pieza($record)?->responsable?->codigo),
                TextColumn::make('cantidad')
                    ->label('Cantidad')
                    ->formatStateUsing(fn ($state) => Formato::cantidad($state)),
                TextColumn::make('precio_en_conjunto')
                    ->label('Precio dentro del conjunto')
                    ->state(fn (KitComponente $record) => $precios->vigente($record)?->precio)
                    ->formatStateUsing(fn ($state) => '$'.Formato::dinero($state))
                    ->placeholder('—'),
            ])
            ->recordActions([
                Action::make('fijarPrecio')
                    ->label('Fijar precio')
                    ->icon('heroicon-o-currency-dollar')
                    ->schema([
                        TextInput::make('precio')
                            ->label('Precio dentro del conjunto')
                            ->numeric()
                            ->minValue(0)
                            ->required(),
                        Toggle::make('incluye_iva')
                            ->label('Incluye IVA')
                            ->default(true),
                        DatePicker::make('vigente_desde')
                            ->label('Vigente desde')
                            ->default(now())
                            ->required(),
                        Textarea::make('notas')
                            ->label('Notas'),
                    ])
                    ->action(function (KitComponente $record, array $data, Action $action) use ($precios) {
                        AvisarSiFalla::en($action, fn () => $precios->registrar(
                            vendible: $record,
                            precio: (float) $data['precio'],
                            incluyeIva: (bool) ($data['incluye_iva'] ?? false),
                            vigenteDesde: Carbon::parse($data['vigente_desde']),
                            responsable: $this->getOwnerRecord()->responsable,
                            notas: $data['notas'] ?? null,
                            reemplazarErrorDeHoy: true,
                        ));
                    }),
                // Regla 9: no se edita; solo se borra un error de hoy y vuelve el anterior.
                Action::make('borrarPrecioDeHoy')
                    ->label('Borrar precio (error de hoy)')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Solo para corregir un error de hoy. Si había un precio anterior, vuelve a quedar vigente.')
                    ->visible(fn (KitComponente $record) => $this->precioDeHoy($record) !== null)
                    ->action(function (KitComponente $record) {
                        $precio = $this->precioDeHoy($record);

                        if ($precio) {
                            DB::transaction(function () use ($precio) {
                                BorrarErrorDeHoy::reabrirAnterior($precio, ['vendible_type', 'vendible_id', 'talla_id']);
                                $precio->newQueryWithoutScopes()->whereKey($precio->getKey())->delete();
                            });
                        }
                    }),
            ]);
    }

    /** El producto de la pieza, sin el filtro de línea. */
    private function pieza(KitComponente $componente): ?Modelo
    {
        return once(fn () => Modelo::query()->withoutGlobalScopes()->with(['prenda', 'responsable'])
            ->whereIn('id', $this->getOwnerRecord()->componentes()->pluck('modelo_id'))->get()->keyBy('id'))
            ->get($componente->modelo_id);
    }

    /**
     * El último precio de la pieza registrado hoy (el único que se puede borrar).
     */
    private function precioDeHoy(KitComponente $componente): ?PrecioVenta
    {
        return $componente->preciosVenta()->withoutGlobalScopes()
            ->whereDate('created_at', today())
            ->latest('id')
            ->first();
    }
}
