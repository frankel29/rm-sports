<?php

/*
 * Archivo: app/Filament/Concerns/AvisaSiEsCompartido.php
 *
 * Trait para las páginas "Editar" de tallas, tipos de prenda y colegios
 * (BUG-08). Al abrir y al guardar, si el registro también lo usa la otra
 * línea, muestra un aviso amarillo. No impide guardar.
 */

namespace App\Filament\Concerns;

use App\Support\CatalogoCompartido;
use Filament\Notifications\Notification;

trait AvisaSiEsCompartido
{
    protected function afterFill(): void
    {
        $this->avisarSiEsCompartido();
    }

    protected function afterSave(): void
    {
        $this->avisarSiEsCompartido();
    }

    private function avisarSiEsCompartido(): void
    {
        if ($aviso = CatalogoCompartido::aviso($this->record)) {
            Notification::make()->title('Ojo: se comparte con la otra línea')->body($aviso)->warning()->persistent()->send();
        }
    }
}
