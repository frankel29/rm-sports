<?php

/*
 * Archivo: database/seeders/ResponsablesSeeder.php
 *
 * Crea o actualiza las líneas de negocio RM (deportiva) y GL (no deportiva).
 * Es el único seeder que se corre en producción.
 */

namespace Database\Seeders;

use App\Domain\Catalogo\Models\Responsable;
use Illuminate\Database\Seeder;

class ResponsablesSeeder extends Seeder
{
    public function run(): void
    {
        Responsable::query()->updateOrCreate(['codigo' => 'RM'], ['nombre' => 'RM - Línea deportiva']);
        Responsable::query()->updateOrCreate(['codigo' => 'GL'], ['nombre' => 'GL - Línea no deportiva']);
    }
}
