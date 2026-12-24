<?php

/*
 * Archivo: app/Filament/Resources/Modelos/RelationManagers/CostosCompraRelationManager.php
 *
 * Pestaña "Costos de compra" (solo productos comprados): costo por talla o para
 * todas, proveedor, vigencia y línea.
 * Pasa por CostoCompraService (cierra el costo anterior). Corregido BUG-03
 * (2026-12-22): no se edita; lo nuevo cierra la vigencia anterior y solo se
 * borra un error de hoy (BorrarErrorDeHoy).
 */

namespace App\Filament\Resources\Modelos\RelationManagers;

use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\Responsable;
use App\Domain\Catalogo\Models\Talla;
use App\Domain\Materiales\Models\Proveedor;
use App\Domain\Materiales\Services\CostoCompraService;
use App\Filament\Actions\BorrarErrorDeHoy;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class CostosCompraRelationManager extends RelationManager
{
    protected static string $relationship = 'costosCompra';

    protected static ?string $title = 'Costos de compra';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Modelo && $ownerRecord->esComprado();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('talla_id')
                    ->label('Talla (vacío = todas)')
                    ->relationship('talla', 'codigo', fn ($query) => $query->orderBy('orden')),
                TextInput::make('costo')
                    ->label('Costo')
                    ->numeric()
                    ->required(),
                Select::make('proveedor_id')
                    ->label('Proveedor')
                    ->relationship('proveedor', 'nombre')
                    ->searchable(),
                DatePicker::make('vigente_desde')
                    ->label('Vigente desde')
                    ->required(),
                Select::make('responsable_id')
                    ->label('Línea')
                    ->relationship('responsable', 'codigo')
                    ->required(),
                Textarea::make('notas')
                    ->label('Notas')
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Un error del servicio (fecha anterior a otro costo) se muestra como
     * aviso, no como pantalla rota.
     */
    private static function intentar(CreateAction $action, callable $paso): mixed
    {
        try {
            return $paso();
        } catch (InvalidArgumentException $e) {
            Notification::make()->title('No se guardó')->body($e->getMessage())->danger()->send();
            $action->halt();
        }

        return null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('costo')
            ->columns([
                TextColumn::make('talla.codigo')
                    ->label('Talla')
                    ->placeholder('Todas'),
                TextColumn::make('costo')
                    ->label('Costo')
                    ->money('USD'),
                TextColumn::make('proveedor.nombre')
                    ->label('Proveedor'),
                TextColumn::make('vigente_desde')
                    ->label('Vigente desde')
                    ->date(),
                TextColumn::make('vigente_hasta')
                    ->label('Vigente hasta')
                    ->date()
                    ->placeholder('Vigente'),
            ])
            // Regla 9: un costo nuevo cierra el anterior (CostoCompraService); no
            // se edita y solo se borra un error de hoy.
            ->headerActions([
                CreateAction::make()
                    ->label('Registrar nuevo costo')
                    ->using(fn (array $data, CreateAction $action) => static::intentar($action, fn () => app(CostoCompraService::class)->registrar(
                        modelo: $this->getOwnerRecord(),
                        costo: (float) $data['costo'],
                        vigenteDesde: Carbon::parse($data['vigente_desde']),
                        responsable: Responsable::query()->findOrFail($data['responsable_id']),
                        talla: filled($data['talla_id'] ?? null) ? Talla::query()->find($data['talla_id']) : null,
                        proveedor: filled($data['proveedor_id'] ?? null) ? Proveedor::query()->find($data['proveedor_id']) : null,
                        notas: $data['notas'] ?? null,
                    ))),
            ])
            ->recordActions([
                BorrarErrorDeHoy::make(['modelo_id', 'talla_id']),
            ]);
    }
}
