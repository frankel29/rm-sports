<?php

/*
 * Archivo: database/migrations/2026_10_28_100001_create_modelo_partes_table.php
 *
 * Migración.
 * Crea modelo_partes: piezas de un producto que se guarda en una funda (exterior = chompa + pantalón).
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * De qué partes está hecho un producto que se guarda junto (el exterior es
 * chompa + pantalón; el terno caqui, chompa + camisa + pantalón). Cada parte
 * es otro producto del mismo colegio, con su precio suelto y su stock de
 * piezas sueltas (las que quedan cuando se vende solo una parte).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modelo_partes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modelo_id')->constrained('modelos')->cascadeOnDelete();
            $table->foreignId('parte_modelo_id')->constrained('modelos')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['modelo_id', 'parte_modelo_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modelo_partes');
    }
};
