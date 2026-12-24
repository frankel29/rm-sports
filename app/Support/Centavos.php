<?php

/*
 * Archivo: app/Support/Centavos.php
 *
 * Cálculos de dinero en centavos enteros (nunca float para guardar).
 * Qué hace: desde() convierte un monto a centavos, aDecimal() lo devuelve como
 * texto con 2 decimales y repartir() divide un monto en proporción a unos pesos
 * sin perder ni sobrar centavos (método del mayor resto).
 * Lo usan: VentaService, CajaService, CatalogoVentaService, Formato.
 */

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
     * Reparte $monto proporcionalmente a $pesos (método del mayor resto): los
     * centavos sueltos van, de a uno, a las partes con mayor fracción. Si
     * $monto no supera la suma de pesos, ninguna parte supera su peso. Si
     * todos los pesos son cero se reparte en partes iguales. Las claves de
     * $pesos se conservan.
     *
     * @param  array<array-key, int>  $pesos
     * @return array<array-key, int>
     */
    public static function repartir(int $monto, array $pesos): array
    {
        if ($pesos === []) {
            return [];
        }

        if (array_sum($pesos) <= 0) {
            $pesos = array_map(fn () => 1, $pesos);
        }

        $totalPesos = array_sum($pesos);
        $partes = [];
        $restos = [];

        foreach ($pesos as $clave => $peso) {
            $partes[$clave] = intdiv($monto * $peso, $totalPesos);
            $restos[$clave] = ($monto * $peso) % $totalPesos;
        }

        $residuo = $monto - array_sum($partes);
        arsort($restos);

        foreach (array_keys($restos) as $clave) {
            if ($residuo <= 0) {
                break;
            }

            $partes[$clave]++;
            $residuo--;
        }

        return $partes;
    }
}
