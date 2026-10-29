<?php

namespace App\Support\Concerns;

/**
 * Lo que ya se usó (ventas, inventario, otros productos) no se borra: se
 * desactiva. Así el historial nunca queda apuntando a algo que no existe.
 * Lo que no se usó se borra junto con lo que depende solo de él (precios).
 */
trait SeBorraSoloSinUso
{
    /**
     * Por qué no se puede borrar, o null si se puede.
     */
    abstract public function motivoParaNoBorrar(): ?string;

    /**
     * Borra lo que depende solo de este registro (precios, tallas sin uso).
     */
    protected function borrarDependientes(): void {}

    protected static function bootSeBorraSoloSinUso(): void
    {
        static::deleting(function (self $registro) {
            if ($registro->motivoParaNoBorrar() !== null) {
                return false;
            }

            $registro->borrarDependientes();
        });
    }
}
