<?php

/*
 * Archivo: app/Domain/Importacion/Support/CodigosDeLaPlantilla.php
 *
 * Memoria temporal durante una importación: qué código escribió la plantilla
 * (T-TELA) y qué código real le puso el sistema (TELA-TELA_TEST), para que una
 * hoja pueda nombrar a otra. Singleton registrado en ImportacionServiceProvider.
 * Estado: importación fuera del menú; código conservado.
 */

namespace App\Domain\Importacion\Support;

/**
 * En la plantilla técnica una hoja nombra a otra por el código que alguien
 * escribió (codigo_material = T-TELA). El sistema guarda su propio código
 * estándar (TELA-TELA_TEST), así que durante una importación se recuerda
 * qué código escrito corresponde a cuál real.
 */
class CodigosDeLaPlantilla
{
    /** @var array<string, array<string, string>> tipo => [escrito => real] */
    private array $codigos = [];

    public function reiniciar(): void
    {
        $this->codigos = [];
    }

    public function recordar(string $tipo, string $escrito, string $real): void
    {
        $this->codigos[$tipo][mb_strtoupper(trim($escrito))] = $real;
    }

    /**
     * El código real del que se escribió en la plantilla; si no se cargó en
     * esta importación, se usa tal cual (ya es un código del sistema).
     */
    public function real(string $tipo, string $escrito): string
    {
        return $this->codigos[$tipo][mb_strtoupper(trim($escrito))] ?? trim($escrito);
    }
}
