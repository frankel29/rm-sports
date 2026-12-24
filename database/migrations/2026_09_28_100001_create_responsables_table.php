<?php

/*
 * Archivo: database/migrations/2026_09_28_100001_create_responsables_table.php
 *
 * Migración.
 * Crea responsables (líneas de negocio RM/GL) con código único, nombre y activo (regla 14).
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('responsables', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 10)->unique();
            $table->string('nombre');
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('responsables');
    }
};
