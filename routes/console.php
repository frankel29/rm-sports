<?php

/*
 * Archivo: routes/console.php
 *
 * Comandos de consola definidos con closures (solo el "inspire" de ejemplo de
 * Laravel). Los comandos del sistema están en app/Console/Commands.
 */

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
