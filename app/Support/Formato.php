<?php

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
