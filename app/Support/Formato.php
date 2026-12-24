<?php

/*
 * Archivo: app/Support/Formato.php
 *
 * Cómo se muestran y leen los números para la familia.
 * Qué hace: dinero() → "12,50"; cantidad() → "3" o "2,5"; leerNumero() acepta
 * "12,50", "12.50" o "1.234,50" y devuelve el número con punto (null si no es
 * número).
 * Ojo: "1.250" sin coma se lee como 1,25 (no 1250).
 */

namespace App\Support;

/**
 * Cómo se muestran números a la familia: 12,50 y "quedan 3".
 */
class Formato
{
    /**
     * 12.5 → "12,50".
     */
    public static function dinero(string|float|int|null $monto): string
    {
        return number_format(Centavos::desde($monto ?? 0) / 100, 2, ',', '.');
    }

    /**
     * 3.0 → "3", 2.5 → "2,5".
     */
    public static function cantidad(float|int|string|null $cantidad): string
    {
        return rtrim(rtrim(number_format((float) $cantidad, 2, ',', ''), '0'), ',');
    }

    /**
     * Lo que escribe la familia ("12,50", "12.50", "1.234,50") como número
     * con punto decimal; null si no es un número.
     */
    public static function leerNumero(mixed $valor): ?string
    {
        $texto = trim((string) $valor);

        if (str_contains($texto, ',')) {
            $texto = str_replace(['.', ','], ['', '.'], $texto);
        }

        return is_numeric($texto) ? $texto : null;
    }
}
