<?php

/*
 * Archivo: database/seeders/Concerns/SoloFueraDeProduccion.php
 *
 * Trait para seeders de ejemplo: se niegan a correr en producción (abrirían
 * cuentas con contraseña "password" o mezclarían datos falsos con reales).
 */

namespace Database\Seeders\Concerns;

use RuntimeException;

/**
 * Seeders con datos de ejemplo (usuarios con contraseña "password",
 * inventario ficticio): en producción abrirían cuentas a cualquiera o
 * mezclarían datos falsos con los reales. Se niegan a correr ahí.
 */
trait SoloFueraDeProduccion
{
    public function __invoke(array $parameters = [])
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.' tiene datos de ejemplo y no corre en producción.');
        }

        return parent::__invoke($parameters);
    }
}
