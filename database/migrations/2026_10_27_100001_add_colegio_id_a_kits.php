<?php

/*
 * Archivo: database/migrations/2026_10_27_100001_add_colegio_id_a_kits.php
 *
 * Migración.
 * Agrega colegio_id a kits (cada conjunto pertenece a un colegio).
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada conjunto es de un colegio (el interior del Hermano Miguel). Antes se
 * deducía de sus piezas; ahora se guarda para armar su código (UEHM-INTERIOR)
 * y agruparlo sin consultas extra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kits', function (Blueprint $table) {
            $table->foreignId('colegio_id')->nullable()->after('codigo')->constrained('colegios');
        });

        DB::statement(<<<'SQL'
            UPDATE kits SET colegio_id = (
                SELECT modelos.colegio_id
                FROM kit_componentes
                JOIN modelos ON modelos.id = kit_componentes.modelo_id
                WHERE kit_componentes.kit_id = kits.id
                ORDER BY kit_componentes.id
                LIMIT 1
            )
        SQL);
    }

    public function down(): void
    {
        Schema::table('kits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('colegio_id');
        });
    }
};
