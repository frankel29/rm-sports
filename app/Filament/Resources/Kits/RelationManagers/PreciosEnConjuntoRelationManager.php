<?php

namespace App\Filament\Resources\Kits\RelationManagers;

use App\Domain\Catalogo\Models\KitComponente;
use App\Domain\Catalogo\Services\PrecioVentaService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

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
            ->modifyQueryUsing(fn ($query) => $query->with('modelo.responsable'))
            ->columns([
                TextColumn::make('modelo.codigo')
                    ->label('Pieza'),
                TextColumn::make('modelo.responsable.codigo')
                    ->label('Línea')
                    ->badge(),
                TextColumn::make('cantidad')
                    ->label('Cantidad'),
                TextColumn::make('precio_en_conjunto')
                    ->label('Precio dentro del conjunto')
                    ->state(fn (KitComponente $record) => $precios->vigente($record)?->precio)
                    ->money('USD')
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
                    ->action(function (KitComponente $record, array $data) use ($precios) {
                        $precios->registrar(
                            vendible: $record,
                            precio: (float) $data['precio'],
                            incluyeIva: (bool) ($data['incluye_iva'] ?? false),
                            vigenteDesde: Carbon::parse($data['vigente_desde']),
                            responsable: $this->getOwnerRecord()->responsable,
                            notas: $data['notas'] ?? null,
                        );
                    }),
            ]);
    }
}
