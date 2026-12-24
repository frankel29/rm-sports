<?php

/*
 * Archivo: database/migrations/2026_09_28_100013_create_precios_material_table.php
 *
 * Migración.
 * Crea precios_material: precio del material con proveedor y vigencia. La base no deja borrar un material con precios.
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('precios_material', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained('materiales')->restrictOnDelete();
            $table->decimal('precio', 10, 4);
            $table->foreignId('proveedor_id')->nullable()->constrained('proveedores')->nullOnDelete();
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();
            $table->string('origen', 20)->default('CAPTURA');
            $table->text('notas')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('precios_material');
    }
};
