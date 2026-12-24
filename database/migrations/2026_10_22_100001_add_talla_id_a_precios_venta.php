<?php

/*
 * Archivo: database/migrations/2026_10_22_100001_add_talla_id_a_precios_venta.php
 *
 * Migración.
 * Agrega talla_id a precios_venta: precio de un conjunto por talla (NULL = todas las tallas).
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Solo para conjuntos: su precio cambia por talla (el de un SKU ya trae la talla).
        // NULL = aplica a todas las tallas del conjunto.
        Schema::table('precios_venta', function (Blueprint $table) {
            $table->foreignId('talla_id')->nullable()->after('vendible_id')->constrained('tallas')->restrictOnDelete();
            $table->index(['vendible_type', 'vendible_id', 'talla_id']);
        });
    }

    public function down(): void
    {
        Schema::table('precios_venta', function (Blueprint $table) {
            $table->dropIndex(['vendible_type', 'vendible_id', 'talla_id']);
            $table->dropConstrainedForeignId('talla_id');
        });
    }
};
