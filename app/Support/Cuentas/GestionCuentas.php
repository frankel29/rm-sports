<?php

/*
 * Archivo: app/Support/Cuentas/GestionCuentas.php
 *
 * Todo cambio de estado de una cuenta pasa por aquí.
 * Qué hace: registrar (pendiente, sin roles, correo de confirmación),
 * confirmarCorreo (avisa al admin general), crear (activa, sin contraseña,
 * correo para elegirla), reenviarInvitacion, elegirContrasena (una vez),
 * aprobar (roles y línea), rechazar (borra la pendiente), desactivar (cierra
 * sus sesiones) y reactivar; limpia registros sin confirmar después de N días.
 */

namespace App\Support\Cuentas;

use App\Enums\EstadoCuenta;
use App\Enums\RolUsuario;
use App\Models\User;
use App\Notifications\Cuentas\ConfirmarCorreo;
use App\Notifications\Cuentas\CrearContrasena;
use App\Notifications\Cuentas\CuentaAprobada;
use App\Notifications\Cuentas\CuentaPorAprobar;
use App\Notifications\Cuentas\YaTieneCuenta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Todo cambio de estado de una cuenta pasa por aquí. Nadie ve ni escribe la
 * contraseña de otro: la elige cada persona (al registrarse o con el enlace
 * "Crea tu contraseña").
 */
class GestionCuentas
{
    /**
     * Registro desde la pantalla de ingreso: queda pendiente y sin roles.
     * Si el correo ya tiene cuenta, se avisa al dueño y en pantalla se ve lo
     * mismo, para no revelar qué correos existen.
     */
    public function registrar(string $nombre, string $correo, string $contrasena): void
    {
        $correo = Str::lower(trim($correo));

        $this->borrarRegistrosSinConfirmar();

        $existente = User::query()->where('email', $correo)->first();

        if ($existente) {
            $existente->notify(new YaTieneCuenta);

            return;
        }

        $user = new User(['name' => trim($nombre), 'email' => $correo, 'password' => $contrasena, 'roles' => []]);
        $user->estado = EstadoCuenta::PENDIENTE;
        $user->save();

        $user->notify(new ConfirmarCorreo);
    }

    /**
     * Toca el enlace del correo. Si se registró sola, el administrador
     * general recibe el aviso de que hay una cuenta por aprobar.
     */
    public function confirmarCorreo(User $user): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        $user->markEmailAsVerified();

        if ($user->estado === EstadoCuenta::PENDIENTE) {
            Notification::send(User::query()->adminGeneralActivo()->get(), new CuentaPorAprobar($user));
        }
    }

    /**
     * El administrador crea la cuenta sin contraseña; a la persona le llega
     * el enlace para elegirla.
     *
     * @param  array<int, RolUsuario|string>  $roles
     */
    public function crear(string $nombre, string $correo, array $roles, ?int $responsableId, User $por): User
    {
        $user = new User([
            'name' => trim($nombre),
            'email' => Str::lower(trim($correo)),
            'roles' => $roles,
            'responsable_id' => $responsableId,
        ]);
        $user->estado = EstadoCuenta::ACTIVA;
        $user->aprobado_por = $por->getKey();
        $user->aprobado_en = now();
        $user->save();

        $user->notify(new CrearContrasena);

        return $user;
    }

    public function reenviarInvitacion(User $user): void
    {
        if ($user->password !== null) {
            throw new CuentaProtegida('Esta persona ya eligió su contraseña. Si la olvidó, puede crear una nueva desde el ingreso.');
        }

        $user->notify(new CrearContrasena);
    }

    /**
     * Desde el enlace de la invitación. Sirve una sola vez.
     */
    public function elegirContrasena(User $user, string $contrasena): void
    {
        if ($user->password !== null) {
            throw new CuentaProtegida('Este enlace ya se usó.');
        }

        $user->password = $contrasena;
        $user->email_verified_at ??= now();
        $user->save();
    }

    /**
     * @param  array<int, RolUsuario|string>  $roles
     */
    public function aprobar(User $user, array $roles, ?int $responsableId, User $por): void
    {
        if ($user->estado !== EstadoCuenta::PENDIENTE) {
            throw new CuentaProtegida('Esta cuenta no está pendiente.');
        }

        if (! $user->hasVerifiedEmail()) {
            throw new CuentaProtegida('Todavía no confirmó su correo. Espera a que toque el enlace que le llegó.');
        }

        if ($roles === []) {
            throw new CuentaProtegida('Elige al menos un rol.');
        }

        $user->roles = $roles;
        $user->responsable_id = $responsableId;
        $user->estado = EstadoCuenta::ACTIVA;
        $user->aprobado_por = $por->getKey();
        $user->aprobado_en = now();
        $user->save();

        $user->notify(new CuentaAprobada);
    }

    /**
     * Una cuenta pendiente nunca entró, así que no tiene registros: se borra.
     */
    public function rechazar(User $user): void
    {
        if ($user->estado !== EstadoCuenta::PENDIENTE) {
            throw new CuentaProtegida('Solo se rechazan cuentas pendientes. Para quitar el acceso, desactívala.');
        }

        $user->delete();
    }

    /**
     * Ya no entra, y se cierran sus sesiones abiertas en todos los equipos.
     * Sus ventas y movimientos quedan con su nombre.
     */
    public function desactivar(User $user, User $por): void
    {
        if ($user->is($por)) {
            throw new CuentaProtegida('No puedes desactivar tu propia cuenta.');
        }

        if ($user->estado !== EstadoCuenta::ACTIVA) {
            throw new CuentaProtegida('Esta cuenta no está activa.');
        }

        DB::transaction(function () use ($user) {
            $user->estado = EstadoCuenta::INACTIVA;
            $user->desactivado_en = now();
            // Invalida el "recordarme" de cualquier equipo.
            $user->setRememberToken(Str::random(60));
            $user->save();

            DB::table('sessions')->where('user_id', $user->getKey())->delete();
        });
    }

    public function reactivar(User $user): void
    {
        if ($user->estado !== EstadoCuenta::INACTIVA) {
            throw new CuentaProtegida('Esta cuenta no está inactiva.');
        }

        $user->estado = EstadoCuenta::ACTIVA;
        $user->desactivado_en = null;
        $user->save();
    }

    /**
     * Registros que nunca confirmaron el correo: se limpian solos para que
     * la lista de pendientes no se llene de cuentas falsas.
     */
    public function borrarRegistrosSinConfirmar(): int
    {
        return User::query()
            ->where('estado', EstadoCuenta::PENDIENTE)
            ->whereNull('email_verified_at')
            ->where('created_at', '<', now()->subDays(config('cuentas.dias_pendiente_sin_confirmar')))
            ->delete();
    }
}
