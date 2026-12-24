<?php

/*
 * Archivo: database/migrations/2026_10_21_100003_create_venta_lineas_table.php
 *
 * Migración.
 * Crea venta_lineas: pieza, cabecera de conjunto o componente, con SKU, conjunto, línea, cantidad, precio, subtotal, descuento y total.
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PIEZA = prenda suelta; CONJUNTO = cabecera del conjunto (sin SKU);
        // COMPONENTE = cada pieza del conjunto (parent_id = la cabecera).
        // Los montos por línea RM/GL salen de PIEZA + COMPONENTE (cada uno con su responsable).
        Schema::create('venta_lineas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('venta_lineas')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->foreignId('sku_id')->nullable()->constrained('skus')->restrictOnDelete();
            $table->foreignId('kit_id')->nullable()->constrained('kits')->restrictOnDelete();
            $table->foreignId('responsable_id')->constrained('responsables')->restrictOnDelete();
            $table->decimal('cantidad', 10, 2);
            $table->decimal('precio_unitario', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->decimal('descuento', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venta_lineas');
    }
};
