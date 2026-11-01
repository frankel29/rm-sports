<?php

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
