<?php

/*
 * Archivo: app/Filament/Actions/BorrarErrorDeHoy.php
 *
 * Botón "Borrar (error de hoy)" para registros con vigencia (precios de
 * venta, precios de materiales, costos de compra, tarifas, IVA).
 * Qué hace: regla 9, nunca se sobrescribe un precio. No hay "Editar" y solo
 * se puede borrar lo que se registró HOY (un error de tipeo) o lo que todavía
 * no empieza (fecha futura, REV-11): lo que ya rigió es historia. Al borrarlo,
 * el anterior del mismo grupo vuelve a regir hasta el día antes del siguiente
 * (o sin fin si no hay siguiente), así nunca quedan dos vigentes (REV-10).
 * Lo usan: PreciosVentaRelationManager, PreciosRelationManager (materiales),
 * CostosCompraRelationManager, TarifaManoObrasTable y ConfiguracionIvasTable.
 */

namespace App\Filament\Actions;

use Filament\Actions\DeleteAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class BorrarErrorDeHoy
{
    /**
     * @param  array<int, string>  $grupo  columnas que identifican la misma serie
     *                                     de vigencias (ej. ['material_id'])
     */
    public static function make(array $grupo = []): DeleteAction
    {
        return DeleteAction::make()
            ->label('Borrar (error de hoy)')
            ->modalHeading('¿Borrar este registro de hoy?')
            ->modalDescription('Solo para corregir un error de hoy. Si había uno anterior, vuelve a quedar vigente.')
            ->visible(fn (Model $record) => static::sePuedeBorrar($record))
            ->using(function (Model $record) use ($grupo) {
                return DB::transaction(function () use ($record, $grupo) {
                    static::reabrirAnterior($record, $grupo);

                    return (bool) $record->newQueryWithoutScopes()->whereKey($record->getKey())->delete();
                });
            });
    }

    /** Registrado hoy, o con fecha que todavía no empieza. */
    public static function sePuedeBorrar(Model $record): bool
    {
        return ($record->created_at?->isToday() ?? false)
            || ($record->vigente_desde?->isAfter(today()) ?? false);
    }

    /**
     * El anterior del mismo grupo que este cerró (vigente_hasta = un día antes
     * de que empezara este) vuelve a regir: hasta el día antes del siguiente
     * del grupo, o sin fin si no hay siguiente (REV-10). Sin eventos de
     * modelo: el filtro por línea no debe cambiarle la línea.
     */
    public static function reabrirAnterior(Model $record, array $grupo): void
    {
        $delGrupo = function () use ($record, $grupo) {
            $query = $record->newQueryWithoutScopes()->whereKeyNot($record->getKey());

            foreach ($grupo as $columna) {
                $record->{$columna} === null ? $query->whereNull($columna) : $query->where($columna, $record->{$columna});
            }

            return $query;
        };

        $siguiente = $delGrupo()->whereDate('vigente_desde', '>', $record->vigente_desde)->orderBy('vigente_desde')->first();

        $delGrupo()
            ->whereDate('vigente_hasta', $record->vigente_desde->copy()->subDay())
            ->update(['vigente_hasta' => $siguiente?->vigente_desde->copy()->subDay()]);
    }
}
