<?php

namespace App\Support;

/**
 * Los montos se calculan en centavos enteros y se guardan como DECIMAL(…,2):
 * así repartir un descuento entre piezas nunca deja un centavo suelto.
 */
final class Centavos
{
    public static function desde(string|int|float|null $monto): int
    {
        return (int) round(((float) ($monto ?? 0)) * 100);
    }

    public static function aDecimal(int $centavos): string
    {
        $signo = $centavos < 0 ? '-' : '';
        $centavos = abs($centavos);

        return sprintf('%s%d.%02d', $signo, intdiv($centavos, 100), $centavos % 100);
    }

    /**
     * Reparte $monto proporcionalmente a $pesos; el residuo de redondeo va al
     * peso más grande. Las claves de $pesos se conservan.
     *
     * @param  array<array-key, int>  $pesos
     * @return array<array-key, int>
     */
    public static function repartir(int $monto, array $pesos): array
    {
        $totalPesos = array_sum($pesos);

        if ($totalPesos <= 0) {
            return array_map(fn () => 0, $pesos);
        }

        $partes = array_map(fn (int $peso) => intdiv($monto * $peso, $totalPesos), $pesos);
        $residuo = $monto - array_sum($partes);

        if ($residuo !== 0) {
            $partes[array_search(max($pesos), $pesos, true)] += $residuo;
        }

        return $partes;
    }
}
