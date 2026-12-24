<?php

/*
 * Archivo: database/migrations/2026_12_23_100001_add_reverso_unico_a_movimientos.php
 *
 * Migración (REV-01).
 * Un movimiento solo se puede reversar una vez: índice único en
 * movimiento_reversado_id de los dos kardex. Aunque dos personas anulen la
 * misma venta en el mismo instante, la base rechaza el segundo reverso.
 * (NULL se repite sin problema: los movimientos que no son reverso.)
 * Reversible: down() quita los índices.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_inventario', function (Blueprint $table) {
            $table->unique('movimiento_reversado_id', 'movimientos_inventario_reverso_unico');
        });

        Schema::table('movimientos_material', function (Blueprint $table) {
            $table->unique('movimiento_reversado_id', 'movimientos_material_reverso_unico');
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_inventario', function (Blueprint $table) {
            $table->dropUnique('movimientos_inventario_reverso_unico');
        });

        Schema::table('movimientos_material', function (Blueprint $table) {
            $table->dropUnique('movimientos_material_reverso_unico');
        });
    }
};
