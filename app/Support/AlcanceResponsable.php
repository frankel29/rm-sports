<?php

/*
 * Archivo: app/Support/AlcanceResponsable.php
 *
 * Saber la línea (RM/GL) del usuario conectado y poder ignorarla.
 * Qué hace: activo() es verdadero si hay usuario con línea asignada y no se
 * está ignorando; idActual() devuelve esa línea; ignorar(fn) ejecuta código sin
 * filtro de línea (lo usan la venta, la caja, los cambios y Conjuntos).
 * Sin usuario (consola, seeders, tests sin actingAs) nunca se filtra.
 */

namespace App\Support;

/**
 * Resuelve el alcance (línea de negocio) del usuario autenticado.
 *
 * Sin usuario autenticado (CLI, seeders, tests sin actingAs) no hay alcance:
 * nunca se filtra nada fuera de una request real del panel.
 */
class AlcanceResponsable
{
    private static int $ignorando = 0;

    public static function activo(): bool
    {
        return self::$ignorando === 0 && auth()->check() && auth()->user()->responsable_id !== null;
    }

    public static function idActual(): ?int
    {
        return auth()->check() ? auth()->user()->responsable_id : null;
    }

    /**
     * Ejecuta $callback sin filtro por línea. Lo usa la venta: cualquier
     * vendedor o admin de línea vende productos de RM y de GL en la misma
     * venta, y cada línea de la venta toma su responsable del modelo.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function ignorar(callable $callback): mixed
    {
        self::$ignorando++;

        try {
            return $callback();
        } finally {
            self::$ignorando--;
        }
    }
}
