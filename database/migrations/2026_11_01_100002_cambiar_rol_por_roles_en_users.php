<?php

/*
 * Archivo: database/migrations/2026_11_01_100002_cambiar_rol_por_roles_en_users.php
 *
 * Migración.
 * Cambia el rol único de users por una lista de roles (JSON) y convierte los datos existentes.
 * Reversible: down() deshace exactamente lo que hace up().
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Una persona puede tener varios roles (ej. vendedora y taller).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('roles')->default('[]')->after('estado');
        });

        DB::table('users')->orderBy('id')->each(function (object $user) {
            DB::table('users')->where('id', $user->id)->update(['roles' => json_encode([$user->rol])]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('rol');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('rol', 20)->default('VENDEDOR')->after('password');
        });

        DB::table('users')->orderBy('id')->each(function (object $user) {
            $roles = json_decode($user->roles, true) ?: [];
            $rol = in_array('ADMIN', $roles, true) ? 'ADMIN' : ($roles[0] ?? 'VENDEDOR');
            DB::table('users')->where('id', $user->id)->update(['rol' => $rol]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('roles');
        });
    }
};
