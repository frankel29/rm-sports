<?php

/*
 * Archivo: database/migrations/2026_10_21_100005_create_demandas_no_atendidas_table.php
 *
 * Migración.
 * Crea demandas_no_atendidas: producto, talla, SKU (si existe), línea, cantidad, canal, fecha y usuario (regla 11).
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lo que un cliente pidió y no se le pudo vender (regla 11): por SKU, o por
        // modelo + talla cuando esa talla no existe como SKU.
        Schema::create('demandas_no_atendidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modelo_id')->constrained('modelos')->restrictOnDelete();
            $table->foreignId('talla_id')->nullable()->constrained('tallas')->restrictOnDelete();
            $table->foreignId('sku_id')->nullable()->constrained('skus')->restrictOnDelete();
            $table->foreignId('responsable_id')->constrained('responsables')->restrictOnDelete();
            $table->decimal('cantidad', 10, 2)->default(1);
            $table->string('canal', 20)->default('LOCAL');
            $table->date('fecha_hecho');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('nota')->nullable();
            $table->timestamps();

            $table->index('fecha_hecho');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandas_no_atendidas');
    }
};
