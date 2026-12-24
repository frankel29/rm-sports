<?php

/*
 * Archivo: app/Domain/Inventario/Exceptions/MovimientoInmutableException.php
 *
 * Error que se lanza al intentar editar o borrar un movimiento de inventario
 * (regla 6: los errores se corrigen con un movimiento de reverso).
 * Lo lanza: el trait EsInmutable.
 */

namespace App\Domain\Inventario\Exceptions;

use RuntimeException;

class MovimientoInmutableException extends RuntimeException
{
    public static function paraOperacion(string $operacion): self
    {
        return new self("Los movimientos de inventario son inmutables: no se permite {$operacion}. Registre un movimiento de reverso.");
    }
}
