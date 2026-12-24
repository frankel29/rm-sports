<?php

/*
 * Archivo: database/migrations/2026_10_21_100001_create_cajas_table.php
 *
 * Migración.
 * Crea cajas (una por día, abierta/cerrada) y caja_lineas (una por línea de negocio con inicial, vendido, esperado, contado y diferencia).
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cajas', function (Blueprint $table) {
            $table->id();
            $table->date('fecha')->unique();
            $table->string('estado', 20);
            $table->foreignId('abierta_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('abierta_en');
            $table->foreignId('cerrada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cerrada_en')->nullable();
            $table->text('nota')->nullable();
            $table->timestamps();
        });

        // Una fila por línea de negocio: cada línea (RM, GL) tiene su propia caja física.
        // vendido / esperado / diferencia se guardan como fotografía al cerrar.
        Schema::create('caja_lineas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caja_id')->constrained('cajas')->cascadeOnDelete();
            $table->foreignId('responsable_id')->constrained('responsables')->restrictOnDelete();
            $table->decimal('monto_inicial', 12, 2);
            $table->decimal('vendido', 12, 2)->nullable();
            $table->decimal('esperado', 12, 2)->nullable();
            $table->decimal('contado', 12, 2)->nullable();
            $table->decimal('diferencia', 12, 2)->nullable();
            $table->timestamps();

            $table->unique(['caja_id', 'responsable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('caja_lineas');
        Schema::dropIfExists('cajas');
    }
};
