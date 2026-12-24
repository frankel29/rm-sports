<?php

/*
 * Archivo: app/Support/Codigo.php
 *
 * Estándar de códigos (regla 17): nadie los escribe.
 * Qué hace: segmento() convierte un texto en un nivel del código (mayúsculas,
 * sin tildes, "_" entre palabras, sin palabras menores); unir() junta niveles
 * con "-"; unico() agrega 2, 3... si el código ya existe.
 * Lo usa: el trait GeneraCodigo en cada modelo con código.
 */

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Estándar único de códigos: nadie los escribe, se arman de lo general a lo
 * particular (COLEGIO-PRENDA-TALLA), en mayúsculas, sin tildes, con "-" entre
 * niveles y "_" entre palabras de un mismo nivel (SACO_LANA). Solo llevan lo
 * que nunca cambia: la línea (RM/GL) va en su propia columna.
 */
class Codigo
{
    /** Palabras que no aportan al código: "Saco de lana" → SACO_LANA. */
    private const PALABRAS_MENORES = ['DE', 'DEL', 'LA', 'LAS', 'LOS', 'EL', 'Y', 'E', 'CON', 'PARA'];

    /**
     * Un nivel del código: "Pantalón de lana" → PANTALON_LANA.
     */
    public static function segmento(?string $texto): string
    {
        $palabras = preg_split('/[^A-Z0-9]+/', mb_strtoupper(Str::ascii((string) $texto)), -1, PREG_SPLIT_NO_EMPTY);
        $utiles = array_values(array_diff($palabras, self::PALABRAS_MENORES));

        return implode('_', $utiles ?: $palabras);
    }

    /**
     * Une los niveles con "-", saltando los vacíos.
     */
    public static function unir(?string ...$niveles): string
    {
        return implode('-', array_filter($niveles, fn (?string $nivel) => filled($nivel)));
    }

    /**
     * El código no se repite: si ya existe en otro registro se le agrega un
     * número (UEHM, UEHM2, UEHM3...).
     */
    public static function unico(Model $registro, string $base): string
    {
        $codigo = $base;

        for ($n = 2; self::enUso($registro, $codigo); $n++) {
            $codigo = $base.$n;
        }

        return $codigo;
    }

    private static function enUso(Model $registro, string $codigo): bool
    {
        return $registro->newQueryWithoutScopes()
            ->where('codigo', $codigo)
            ->when($registro->exists, fn ($query) => $query->whereKeyNot($registro->getKey()))
            ->exists();
    }
}
