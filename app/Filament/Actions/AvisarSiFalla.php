<?php

/*
 * Archivo: app/Filament/Actions/AvisarSiFalla.php
 *
 * Convierte un error de regla de negocio (InvalidArgumentException de un
 * servicio: "ya tiene un precio desde esa fecha", "rango al revés"...) en un
 * aviso rojo con el mensaje, en vez de una pantalla de error (REV-03).
 * Detiene la acción para que el formulario siga abierto y se pueda corregir.
 */

namespace App\Filament\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use InvalidArgumentException;

class AvisarSiFalla
{
    /**
     * @template T
     *
     * @param  callable(): T  $paso
     * @return T
     */
    public static function en(Action $action, callable $paso, string $titulo = 'No se guardó'): mixed
    {
        try {
            return $paso();
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($titulo)->body($e->getMessage())->danger()->send();
            $action->halt();
        }

        return null;
    }
}
