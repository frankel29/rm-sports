<?php

/*
 * Archivo: app/Http/Controllers/CuentaController.php
 *
 * Enlaces que llegan al correo (rutas /cuenta/..., firmadas y con vencimiento).
 * Qué hace: confirmar() marca el correo como confirmado (y avisa al admin
 * general si la cuenta está pendiente); formularioContrasena() y
 * guardarContrasena() permiten elegir la contraseña una sola vez desde la
 * invitación. Si cambió el correo de la cuenta, el enlace deja de servir.
 */

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Cuentas\CuentaProtegida;
use App\Support\Cuentas\GestionCuentas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Los enlaces que llegan al correo. Van firmados y vencen; no piden haber
 * entrado (una cuenta pendiente o sin contraseña todavía no puede entrar).
 */
class CuentaController
{
    public function __construct(private GestionCuentas $cuentas) {}

    public function confirmar(User $user, string $hash): View
    {
        $this->verificarHash($user, $hash);

        $this->cuentas->confirmarCorreo($user);

        return view('cuenta.mensaje', [
            'titulo' => 'Correo confirmado',
            'mensaje' => $user->estaActiva()
                ? 'Ya puedes entrar con tu correo y tu contraseña.'
                : 'Gracias. Ahora el administrador revisará tu cuenta; cuando la apruebe te llegará un correo.',
            'mostrarIngreso' => $user->estaActiva(),
        ]);
    }

    public function formularioContrasena(Request $request, User $user, string $hash): View
    {
        $this->verificarHash($user, $hash);

        if ($user->password !== null) {
            return $this->enlaceUsado();
        }

        return view('cuenta.crear-contrasena', ['user' => $user, 'accion' => $request->fullUrl()]);
    }

    public function guardarContrasena(Request $request, User $user, string $hash): View|RedirectResponse
    {
        $this->verificarHash($user, $hash);

        $datos = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [], ['password' => 'contraseña']);

        try {
            $this->cuentas->elegirContrasena($user, $datos['password']);
        } catch (CuentaProtegida) {
            return $this->enlaceUsado();
        }

        return view('cuenta.mensaje', [
            'titulo' => 'Contraseña guardada',
            'mensaje' => 'Listo. Ya puedes entrar con tu correo y la contraseña que elegiste.',
            'mostrarIngreso' => true,
        ]);
    }

    /**
     * El enlace deja de servir si cambiaron el correo de la cuenta.
     */
    private function verificarHash(User $user, string $hash): void
    {
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);
    }

    private function enlaceUsado(): View
    {
        return view('cuenta.mensaje', [
            'titulo' => 'Este enlace ya se usó',
            'mensaje' => 'Tu contraseña ya fue creada. Si la olvidaste, usa "¿Olvidaste tu contraseña?" en el ingreso.',
            'mostrarIngreso' => true,
        ]);
    }
}
