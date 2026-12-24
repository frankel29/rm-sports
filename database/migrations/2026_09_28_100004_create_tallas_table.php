<?php

/*
 * Archivo: database/migrations/2026_09_28_100004_create_tallas_table.php
 *
 * Migración.
 * Crea tallas: código único, orden y tipo (numérica/letra).
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tallas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 10)->unique();
            $table->integer('orden');
            $table->string('tipo', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tallas');
    }
};
