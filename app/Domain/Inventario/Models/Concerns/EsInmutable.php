<?php

/*
 * Archivo: app/Domain/Inventario/Models/Concerns/EsInmutable.php
 *
 * Trait que impide actualizar o borrar un registro desde Eloquent (lanza
 * MovimientoInmutableException). En PostgreSQL además hay un trigger que lo
 * impide en la base (migración add_inmutabilidad_trigger_a_movimientos).
 * Lo usan: MovimientoInventario y MovimientoMaterial.
 */

namespace App\Domain\Inventario\Models\Concerns;

use App\Domain\Inventario\Exceptions\MovimientoInmutableException;

trait EsInmutable
{
    public static function bootEsInmutable(): void
    {
        static::updating(function (): void {
            throw MovimientoInmutableException::paraOperacion('actualizar un movimiento');
        });

        static::deleting(function (): void {
            throw MovimientoInmutableException::paraOperacion('eliminar un movimiento');
        });
    }
}
