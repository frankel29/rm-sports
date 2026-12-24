<?php

/*
 * Archivo: database/migrations/2026_09_28_100008_create_kits_table.php
 *
 * Migración.
 * Crea kits (conjuntos en fundas separadas): código, nombre, línea dueña, activo y notas.
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kits', function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->unique();
            $table->string('nombre');
            $table->foreignId('responsable_id')->constrained('responsables')->restrictOnDelete();
            $table->boolean('activo')->default(true);
            $table->text('notas')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kits');
    }
};
