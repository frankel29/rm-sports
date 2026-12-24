<?php

/*
 * Archivo: database/migrations/2026_09_28_100010_create_configuraciones_iva_table.php
 *
 * Migración.
 * Crea configuraciones_iva: porcentaje con vigente_desde / vigente_hasta (regla 13).
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuraciones_iva', function (Blueprint $table) {
            $table->id();
            $table->decimal('porcentaje', 5, 2);
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuraciones_iva');
    }
};
