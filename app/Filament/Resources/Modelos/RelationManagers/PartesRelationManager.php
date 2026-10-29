<?php

namespace App\Filament\Resources\Modelos\RelationManagers;

use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Catalogo\Models\ModeloParte;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

/**
 * De qué partes está hecho un producto que se guarda junto (exterior =
 * chompa + pantalón). Cada parte es otro producto del mismo colegio con su
 * propio precio suelto; el producto completo conserva el suyo.
 */
class PartesRelationManager extends RelationManager
{
    protected static string $relationship = 'partes';

    protected static ?string $title = 'Partes';

    protected static ?string $modelLabel = 'parte';

    public function form(Schema $schema): Schema
    {
        /** @var Modelo $producto */
        $producto = $this->getOwnerRecord();

        return $schema
            ->components([
                Select::make('parte_modelo_id')
                    ->label('Parte')
                    ->helperText('Otro producto del mismo colegio, con su precio cuando se vende solo (ej. Chompa). Si no existe, créalo primero en Productos.')
                    ->options(fn () => Modelo::query()
                        ->with('prenda')
                        ->where('colegio_id', $producto->colegio_id)
                        ->whereKeyNot($producto->id)
                        ->whereDoesntHave('partes')
                        ->get()
                        ->mapWithKeys(fn (Modelo $m) => [$m->id => $m->prenda->nombre]))
                    ->unique(table: 'modelo_partes', modifyRuleUsing: fn (Unique $rule) => $rule->where('modelo_id', $producto->id))
                    ->validationMessages(['unique' => 'Esa parte ya está agregada.'])
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('Para vender solo una parte: sale el producto completo y las otras partes quedan sueltas en inventario.')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('parte.prenda'))
            ->columns([
                TextColumn::make('parte.prenda.nombre')
                    ->label('Parte'),
            ])
            ->headerActions([
                CreateAction::make()->label('Agregar parte'),
            ])
            ->recordActions([
                DeleteAction::make()->label('Quitar'),
            ])
            ->emptyStateHeading('Sin partes')
            ->emptyStateDescription('Agrégalas solo si este producto se guarda junto y a veces se vende una parte sola (exterior, terno caqui).');
    }

    /**
     * La pestaña solo tiene sentido en productos que pueden tener partes:
     * no en las que ya son parte de otro.
     */
    public static function canViewForRecord($ownerRecord, string $pageClass): bool
    {
        return ! ModeloParte::query()->where('parte_modelo_id', $ownerRecord->getKey())->exists();
    }
}
