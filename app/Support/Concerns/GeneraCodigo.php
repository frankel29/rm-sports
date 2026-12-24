<?php

/*
 * Archivo: app/Support/Concerns/GeneraCodigo.php
 *
 * Trait: el registro arma su código al crearse según su codigoBase() y lo
 * vuelve único; regenerarCodigo() lo rehace para datos antiguos (codigos:ordenar).
 */

namespace App\Support\Concerns;

use App\Support\Codigo;

/**
 * El modelo arma su propio código al crearse (ver App\Support\Codigo). Los
 * formularios no lo envían; si llega uno escrito a mano, se ignora.
 */
trait GeneraCodigo
{
    /**
     * El código según el estándar, antes de evitar repetidos.
     */
    abstract public function codigoBase(): string;

    protected static function bootGeneraCodigo(): void
    {
        static::creating(function (self $registro) {
            $registro->codigo = Codigo::unico($registro, $registro->codigoBase());
        });
    }

    /**
     * Vuelve a armar el código con el estándar (para ordenar datos antiguos).
     */
    public function regenerarCodigo(): bool
    {
        $codigo = Codigo::unico($this, $this->codigoBase());

        if ($codigo === $this->codigo) {
            return false;
        }

        $this->codigo = $codigo;
        $this->saveQuietly();

        return true;
    }
}
