<?php

/*
 * Archivo: app/Domain/Importacion/DTO/ImportacionResultado.php
 *
 * Resultado de importar una hoja de Excel: filas procesadas, creadas,
 * actualizadas y errores por fila.
 * Lo usa: ImportarPlantillaService y la página ImportarPlantilla (fuera del menú).
 */

namespace App\Domain\Importacion\DTO;

class ImportacionResultado
{
    /**
     * @param  array<int, string>  $errores  número de fila (según el Excel) => mensaje de error
     */
    public function __construct(
        public readonly string $hoja,
        public readonly int $filasValidas,
        public readonly int $filasConError,
        public readonly array $errores,
    ) {}

    public function conError(): bool
    {
        return $this->filasConError > 0;
    }
}
