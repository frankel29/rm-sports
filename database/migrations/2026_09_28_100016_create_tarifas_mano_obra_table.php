<?php

/*
 * Archivo: database/migrations/2026_09_28_100016_create_tarifas_mano_obra_table.php
 *
 * Migración.
 * Crea tarifas_mano_obra: prenda, operación, forma de pago, valor, línea y vigencia.
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tarifas_mano_obra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prenda_id')->constrained('prendas')->restrictOnDelete();
            $table->string('operacion');
            $table->string('forma_pago', 20);
            $table->decimal('valor', 10, 2);
            $table->foreignId('responsable_id')->constrained('responsables')->restrictOnDelete();
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();
            $table->text('notas')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tarifas_mano_obra');
    }
};
