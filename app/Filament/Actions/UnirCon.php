<?php

/*
 * Archivo: app/Filament/Actions/UnirCon.php
 *
 * Botón "Unir con…" de las listas de Colegios y Tipos de prenda (BUG-09 y
 * BUG-10, parte B). Solo lo ve el administrador general.
 * Qué hace: en la fila del REPETIDO, se elige el que se queda; el aviso dice
 * qué se va a mover; al confirmar llama a UnirCatalogoService. Si hay
 * choques o un error, se muestra como aviso y no se cambia nada.
 */

namespace App\Filament\Actions;

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Prenda;
use App\Domain\Catalogo\Services\UnirCatalogoService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class UnirCon
{
    public static function make(): Action
    {
        return Action::make('unir')
            ->label('Unir con…')
            ->icon(Heroicon::OutlinedArrowsPointingIn)
            ->color('gray')
            ->visible(fn () => (bool) auth()->user()?->esAdminGeneral())
            ->modalHeading(fn (Model $record) => "Unir \"{$record->nombre}\" con otro")
            ->modalDescription(fn (Model $record) => static::descripcion($record))
            ->modalSubmitActionLabel('Unir')
            ->schema([
                Select::make('se_queda_id')
                    ->label('¿Cuál se queda?')
                    ->helperText('Todo lo de esta fila pasa al que elijas. Esta fila desaparece.')
                    ->options(fn (Model $record) => $record::query()->whereKeyNot($record->getKey())->orderBy('nombre')
                        ->get()->mapWithKeys(fn (Model $m) => [$m->getKey() => "{$m->nombre} ({$m->codigo})"]))
                    ->searchable()
                    ->required(),
            ])
            ->action(function (array $data, Model $record, Action $action) {
                $servicio = app(UnirCatalogoService::class);
                $seQueda = $record::query()->findOrFail($data['se_queda_id']);

                try {
                    $resultado = $record instanceof Colegio
                        ? $servicio->unirColegios($record, $seQueda, auth()->user())
                        : $servicio->unirPrendas($record, $seQueda, auth()->user());
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title('No se unió')->body($e->getMessage())->danger()->persistent()->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title("Unido con {$seQueda->nombre}")
                    ->body("Se movieron {$resultado['productos']} producto(s).")
                    ->success()
                    ->send();
            });
    }

    private static function descripcion(Model $record): string
    {
        $productos = $record->modelos()->withoutGlobalScopes()->count();
        $extra = $record instanceof Colegio
            ? ' y '.$record->conjuntos()->withoutGlobalScopes()->count().' conjunto(s)'
            : ($record instanceof Prenda ? ' y '.$record->tarifasManoObra()->withoutGlobalScopes()->count().' tarifa(s)' : '');

        return "Se moverán {$productos} producto(s){$extra} al que elijas. Ventas, inventario y precios no cambian; los códigos se rearman.";
    }
}
