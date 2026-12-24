<?php

/*
 * Archivo: app/Domain/Catalogo/Services/NombresCatalogo.php
 *
 * Evita colegios y tipos de prenda repetidos (BUG-09 y BUG-10, parte A).
 * Qué hace: compara nombres "normalizados": sin tildes ni mayúsculas, con "_"
 * y signos como espacio y, en colegios, sin "Unidad Educativa" / "U.E.".
 * Así "hermano miguel" = "Unidad Educativa Hermano Miguel" y
 * "Chompa_deportiva" = "chompa deportiva".
 *  - colegioRepetido() / prendaRepetida(): el que ya existe con ese nombre.
 *  - colegioDentroDePrenda(): "Saco del Hermano Miguel" lleva el colegio.
 *  - pareceUnaPrenda(): "Falda Azul" escrito como colegio (solo aviso).
 * Lo usan: ColegioForm, PrendaForm, el "+" de Productos y UnirCatalogoService.
 */

namespace App\Domain\Catalogo\Services;

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Prenda;
use Illuminate\Support\Str;

class NombresCatalogo
{
    /** "Unidad Educativa", "U.E.", "UE" al inicio no distinguen un colegio. */
    private const PREFIJO_COLEGIO = '/^(unidad educativa|u e|ue)\s+/';

    /** Palabras que no cuentan al buscar el colegio dentro de un nombre. */
    private const MENORES = ['de', 'del', 'la', 'las', 'los', 'el', 'y', 'e'];

    public static function normalizar(?string $texto): string
    {
        $texto = mb_strtolower(Str::ascii((string) $texto));
        $texto = preg_replace('/[^a-z0-9]+/', ' ', $texto);

        return trim(preg_replace('/\s+/', ' ', $texto));
    }

    public static function normalizarColegio(?string $nombre): string
    {
        return trim(preg_replace(self::PREFIJO_COLEGIO, '', self::normalizar($nombre)));
    }

    /**
     * El colegio que ya tiene ese nombre (otro que $exceptoId), o null.
     */
    public static function colegioRepetido(?string $nombre, ?int $exceptoId = null): ?Colegio
    {
        $buscado = self::normalizarColegio($nombre);

        if ($buscado === '') {
            return null;
        }

        return Colegio::query()
            ->when($exceptoId, fn ($q) => $q->whereKeyNot($exceptoId))
            ->get(['id', 'codigo', 'nombre', 'activo'])
            ->first(fn (Colegio $c) => self::normalizarColegio($c->nombre) === $buscado);
    }

    /**
     * El tipo de prenda que ya tiene ese nombre (otro que $exceptoId), o null.
     */
    public static function prendaRepetida(?string $nombre, ?int $exceptoId = null): ?Prenda
    {
        $buscado = self::normalizar($nombre);

        if ($buscado === '') {
            return null;
        }

        return Prenda::query()
            ->when($exceptoId, fn ($q) => $q->whereKeyNot($exceptoId))
            ->get(['id', 'codigo', 'nombre'])
            ->first(fn (Prenda $p) => self::normalizar($p->nombre) === $buscado);
    }

    /**
     * El colegio cuyo nombre aparece dentro del nombre de un tipo de prenda
     * ("Saco del Hermano Miguel" → Hermano Miguel), o null. Se busca el
     * nombre completo del colegio, sin "Unidad Educativa" y sin palabras
     * menores, como palabras enteras.
     */
    public static function colegioDentroDePrenda(?string $nombrePrenda): ?Colegio
    {
        $soloPrenda = self::sinMenores(self::normalizar($nombrePrenda));
        $prenda = " {$soloPrenda} ";

        // REV-22: solo colegios activos, y el nombre debe llevar algo MÁS que el
        // colegio: si es igual ("Falda Azul"), el error está en el colegio, no aquí.
        return Colegio::query()
            ->where('es_generico', false)
            ->where('activo', true)
            ->get(['id', 'nombre'])
            ->first(function (Colegio $c) use ($prenda, $soloPrenda) {
                $colegio = self::sinMenores(self::normalizarColegio($c->nombre));

                return $colegio !== '' && $colegio !== $soloPrenda && str_contains($prenda, " {$colegio} ");
            });
    }

    /**
     * true si el nombre escrito para un colegio es el de un tipo de prenda
     * ("Falda Azul"). Solo para avisar.
     */
    public static function pareceUnaPrenda(?string $nombreColegio): bool
    {
        return self::prendaRepetida($nombreColegio) !== null;
    }

    private static function sinMenores(string $texto): string
    {
        return implode(' ', array_diff(explode(' ', $texto), self::MENORES));
    }
}
