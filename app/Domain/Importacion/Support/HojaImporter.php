<?php

/*
 * Archivo: app/Domain/Importacion/Support/HojaImporter.php
 *
 * Base de los importadores de una hoja de la plantilla técnica.
 * Qué hace: procesa cada fila en su propio savepoint (en PostgreSQL un error
 * aborta la transacción) y junta los errores por fila en ImportacionResultado.
 * Cada hija define nombreHoja() y procesarFila().
 * Estado: importación fuera del menú; código conservado.
 */

namespace App\Domain\Importacion\Support;

use App\Domain\Importacion\DTO\ImportacionResultado;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Un importador por hoja del Excel. Cada fila se procesa en su propio
 * savepoint: si una fila falla, no aborta la transacción completa de la
 * importación (necesario en Postgres, donde un error dentro de una
 * transacción la deja abortada hasta el rollback).
 */
abstract class HojaImporter
{
    abstract public function nombreHoja(): string;

    /**
     * Los códigos que la plantilla escribió y su código real en el sistema.
     */
    protected function codigos(): CodigosDeLaPlantilla
    {
        return app(CodigosDeLaPlantilla::class);
    }

    /**
     * Procesa una fila ya parseada (claves = nombres de columna de la hoja).
     * Debe lanzar una excepción con mensaje claro si la fila es inválida.
     *
     * @param  array<string, mixed>  $fila
     */
    abstract protected function importarFila(array $fila, User $user): void;

    /**
     * @param  array<int, array<string, mixed>>  $filas  número de fila del Excel => fila
     */
    public function importar(array $filas, User $user): ImportacionResultado
    {
        $filasValidas = 0;
        $errores = [];

        foreach ($filas as $numeroFila => $fila) {
            try {
                DB::transaction(fn () => $this->importarFila($fila, $user));
                $filasValidas++;
            } catch (Throwable $e) {
                $errores[$numeroFila] = $e->getMessage();
            }
        }

        return new ImportacionResultado(
            hoja: $this->nombreHoja(),
            filasValidas: $filasValidas,
            filasConError: count($errores),
            errores: $errores,
        );
    }
}
