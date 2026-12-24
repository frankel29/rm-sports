<?php

/*
 * Archivo: database/migrations/2026_11_01_100001_add_estado_a_users.php
 *
 * Migración.
 * Agrega a users el estado de la cuenta (pendiente/activa/inactiva), quién y cuándo la aprobó y cuándo se desactivó.
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('estado', 20)->default('PENDIENTE')->after('password')->index();
            $table->foreignId('aprobado_por')->nullable()->after('estado')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('aprobado_en')->nullable()->after('aprobado_por');
            $table->timestamp('desactivado_en')->nullable()->after('aprobado_en');
            // Sin contraseña = invitación sin aceptar: la persona la elige.
            $table->string('password')->nullable()->change();
        });

        // Las cuentas que ya existen las creó el administrador: siguen entrando.
        DB::table('users')->update(['estado' => 'ACTIVA']);
    }

    public function down(): void
    {
        DB::table('users')->whereNull('password')->update(['password' => '']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable(false)->change();
            $table->dropConstrainedForeignId('aprobado_por');
            $table->dropColumn(['estado', 'aprobado_en', 'desactivado_en']);
        });
    }
};
