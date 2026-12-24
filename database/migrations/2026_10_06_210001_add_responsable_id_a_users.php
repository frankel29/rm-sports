<?php

/*
 * Archivo: database/migrations/2026_10_06_210001_add_responsable_id_a_users.php
 *
 * Migración.
 * Agrega a users la línea (responsable_id, opcional). Sin línea = administrador general.
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // restrictOnDelete, NO nullOnDelete: si al borrar un responsable sus
            // usuarios quedaran con responsable_id = null, se convertirían en
            // administradores generales (escalada de privilegios).
            $table->foreignId('responsable_id')->nullable()->after('rol')
                ->constrained('responsables')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('responsable_id');
        });
    }
};
