<?php

/*
 * Archivo: app/Filament/RelationManagers/PreciosVentaRelationManager.php
 *
 * Pestaña "Precios de venta" de una talla de producto (SKU) o de un conjunto en
 * fundas separadas.
 * Qué hace: historial de precios con vigencia y botón "Registrar nuevo precio"
 * (usa PrecioVentaService: cierra la vigencia del anterior). En un conjunto el
 * precio puede ser por talla.
 * Corregido BUG-03 (2026-12-22): no se edita; lo nuevo cierra la vigencia
 * anterior y solo se borra un error de hoy (BorrarErrorDeHoy).
 */

namespace App\Filament\RelationManagers;

use App\Domain\Catalogo\Models\Kit;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Catalogo\Services\PrecioVentaService;
use App\Filament\Actions\AvisarSiFalla;
use App\Filament\Actions\BorrarErrorDeHoy;
use App\Support\Formato;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

/**
 * Precios de un SKU o de un conjunto. En un conjunto el precio va por talla
 * (talla vacía = mismo precio para todas las tallas).
 */
class PreciosVentaRelationManager extends RelationManager
{
    protected static string $relationship = 'preciosVenta';

    protected static ?string $title = 'Precios de venta';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('precio')
                    ->label('Precio')
                    ->numeric()
                    ->required(),
                Toggle::make('incluye_iva')
                    ->label('Incluye IVA'),
                DatePicker::make('vigente_hasta')
                    ->label('Vigente hasta'),
                Textarea::make('notas')
                    ->label('Notas')
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        $esConjunto = $this->getOwnerRecord() instanceof Kit;

        return $table
            ->recordTitleAttribute('precio')
            ->modifyQueryUsing(fn ($query) => $query->with('talla'))
            ->defaultSort('vigente_desde', 'desc')
            ->columns([
                TextColumn::make('talla.codigo')
                    ->label('Talla')
                    ->placeholder('Todas')
                    ->visible($esConjunto),
                TextColumn::make('precio')
                    ->label('Precio')
                    ->formatStateUsing(fn ($state) => '$'.Formato::dinero($state)),
                IconColumn::make('incluye_iva')
                    ->label('Incluye IVA')
                    ->boolean(),
                TextColumn::make('vigente_desde')
                    ->label('Vigente desde')
                    ->date(),
                TextColumn::make('vigente_hasta')
                    ->label('Vigente hasta')
                    ->date()
                    ->placeholder('Vigente'),
                TextColumn::make('responsable.codigo')
                    ->label('Línea')
                    ->badge(),
            ])
            ->headerActions([
                Action::make('registrarPrecio')
                    ->label('Registrar nuevo precio')
                    ->schema([
                        Select::make('talla_id')
                            ->label('Talla')
                            ->options(fn () => Talla::query()->orderBy('orden')->pluck('codigo', 'id'))
                            ->placeholder('Todas las tallas')
                            ->helperText('La talla del conjunto es la de la prenda principal (ej. la camiseta en el interior).')
                            ->visible($esConjunto),
                        TextInput::make('precio')
                            ->label('Precio')
                            ->numeric()
                            ->required(),
                        Toggle::make('incluye_iva')
                            ->label('Incluye IVA')
                            ->default(true),
                        DatePicker::make('vigente_desde')
                            ->label('Vigente desde')
                            ->default(now())
                            ->required(),
                        Select::make('responsable_id')
                            ->label('Línea')
                            ->options(fn () => Responsable::query()->pluck('codigo', 'id'))
                            ->default(fn () => $this->getOwnerRecord()->responsable_id ?? $this->getOwnerRecord()->modelo?->responsable_id)
                            ->required(),
                        Textarea::make('notas')
                            ->label('Notas')
                            ->columnSpanFull(),
                    ])
                    ->action(function (array $data, Action $action) {
                        AvisarSiFalla::en($action, fn () => app(PrecioVentaService::class)->registrar(
                            vendible: $this->getOwnerRecord(),
                            precio: (float) $data['precio'],
                            incluyeIva: (bool) ($data['incluye_iva'] ?? false),
                            vigenteDesde: Carbon::parse($data['vigente_desde']),
                            responsable: Responsable::query()->findOrFail($data['responsable_id']),
                            notas: $data['notas'] ?? null,
                            talla: filled($data['talla_id'] ?? null) ? Talla::query()->findOrFail($data['talla_id']) : null,
                            reemplazarErrorDeHoy: true,
                        ));
                    }),
            ])
            // Regla 9: un precio no se edita; solo se borra un error de hoy.
            ->recordActions([
                BorrarErrorDeHoy::make(['vendible_type', 'vendible_id', 'talla_id']),
            ]);
    }
}
