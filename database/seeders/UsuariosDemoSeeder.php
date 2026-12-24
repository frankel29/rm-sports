<?php

/*
 * Archivo: database/seeders/UsuariosDemoSeeder.php
 *
 * Usuarios de ejemplo (NO producción): administrador general, admins de línea,
 * vendedor, taller y una cuenta pendiente, con contraseña "password".
 */

namespace Database\Seeders;

use App\Domain\Catalogo\Models\Responsable;
use App\Enums\EstadoCuenta;
use App\Enums\RolUsuario;
use App\Models\User;
use Database\Seeders\Concerns\SoloFueraDeProduccion;
use Illuminate\Database\Seeder;

class UsuariosDemoSeeder extends Seeder
{
    use SoloFueraDeProduccion;

    public function run(): void
    {
        $this->cuenta('admin@rmsports.test', 'Administradora General', [RolUsuario::ADMIN]);

        if ($rm = Responsable::query()->where('codigo', 'RM')->first()) {
            $this->cuenta('admin-rm@rmsports.test', 'Administradora RM', [RolUsuario::ADMIN], $rm->id);
        }

        if ($gl = Responsable::query()->where('codigo', 'GL')->first()) {
            $this->cuenta('admin-gl@rmsports.test', 'Administradora GL', [RolUsuario::ADMIN], $gl->id);
        }

        $this->cuenta('ventas@rmsports.test', 'Vendedora Local', [RolUsuario::VENDEDOR]);
        $this->cuenta('taller@rmsports.test', 'Jefe de Taller', [RolUsuario::TALLER]);

        // Una solicitud esperando aprobación, para probar la pestaña "Pendientes".
        $pendiente = User::query()->firstOrNew(['email' => 'prima@rmsports.test']);
        $pendiente->forceFill([
            'name' => 'Prima (por aprobar)',
            'password' => 'password',
            'roles' => [],
            'estado' => EstadoCuenta::PENDIENTE,
            'email_verified_at' => now(),
        ])->save();
    }

    /**
     * @param  array<int, RolUsuario>  $roles
     */
    private function cuenta(string $correo, string $nombre, array $roles, ?int $responsableId = null): void
    {
        User::query()->firstOrNew(['email' => $correo])->forceFill([
            'name' => $nombre,
            'password' => 'password',
            'roles' => $roles,
            'responsable_id' => $responsableId,
            'estado' => EstadoCuenta::ACTIVA,
            'email_verified_at' => now(),
        ])->save();
    }
}
