<?php

/*
 * Archivo: database/migrations/2026_10_21_100002_create_ventas_table.php
 *
 * Migración.
 * Crea ventas: caja, fecha, vendedor, canal, estado, totales y datos de anulación.
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caja_id')->constrained('cajas')->restrictOnDelete();
            $table->date('fecha_hecho');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('canal', 20)->default('LOCAL');
            $table->string('estado', 20);
            $table->decimal('total_lista', 12, 2);
            $table->decimal('total_descuento', 12, 2);
            $table->decimal('total', 12, 2);
            $table->text('nota')->nullable();
            $table->foreignId('anulada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('anulada_en')->nullable();
            $table->text('motivo_anulacion')->nullable();
            $table->timestamps();

            $table->index('fecha_hecho');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ventas');
    }
};
