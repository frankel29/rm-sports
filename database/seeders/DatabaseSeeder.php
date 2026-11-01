<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ResponsablesSeeder::class);

        // En producción solo lo indispensable: el primer administrador se crea
        // con deploy/crear-admin.sh y el resto de cuentas desde el panel.
        if (app()->isProduction()) {
            return;
        }

        $this->call([
            UsuariosDemoSeeder::class,
            ProveedoresDemoSeeder::class,
            CatalogoDemoSeeder::class,
            MaterialesDemoSeeder::class,
            CosteoDemoSeeder::class,
            InventarioInicialDemoSeeder::class,
        ]);
    }
}
