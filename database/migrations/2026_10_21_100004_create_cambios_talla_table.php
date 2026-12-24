<?php

/*
 * Archivo: database/migrations/2026_10_21_100004_create_cambios_talla_table.php
 *
 * Migración.
 * Crea cambios_talla: caja, talla devuelta y entregada, línea, cantidad, precios y diferencia cobrada.
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cambios_talla', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caja_id')->constrained('cajas')->restrictOnDelete();
            $table->date('fecha_hecho');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('sku_devuelto_id')->constrained('skus')->restrictOnDelete();
            $table->foreignId('sku_entregado_id')->constrained('skus')->restrictOnDelete();
            $table->foreignId('responsable_id')->constrained('responsables')->restrictOnDelete();
            $table->decimal('cantidad', 10, 2);
            $table->decimal('precio_devuelto', 12, 2);
            $table->decimal('precio_entregado', 12, 2);
            $table->decimal('diferencia_cobrada', 12, 2);
            $table->text('nota')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cambios_talla');
    }
};
