<?php

/*
 * Archivo: database/migrations/2026_11_02_100001_add_talla_paso_a_modelos.php
 *
 * Migración.
 * Agrega talla_paso ("de cuánto en cuánto") a modelos: 2 para exteriores, 5 para sacos.
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "De cuánto en cuánto" van las tallas del producto: exteriores de 2 en 2
 * (28, 30… 44), sacos de 5 en 5 (40, 45… 75). Sin esto, el rango tomaba
 * todas las tallas que existen entre desde y hasta, también las de otros
 * productos (el saco 40–75 recibía la 42 y la 44 de los exteriores).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modelos', function (Blueprint $table) {
            $table->unsignedSmallInteger('talla_paso')->nullable()->after('talla_hasta_id');
        });
    }

    public function down(): void
    {
        Schema::table('modelos', function (Blueprint $table) {
            $table->dropColumn('talla_paso');
        });
    }
};
