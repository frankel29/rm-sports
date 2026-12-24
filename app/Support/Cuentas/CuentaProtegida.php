<?php

/*
 * Archivo: app/Support/Cuentas/CuentaProtegida.php
 *
 * Error de negocio de cuentas: dejaría al sistema sin administrador general
 * activo o la cuenta no está en el estado correcto para esa acción. Las
 * pantallas lo muestran como aviso, no como error.
 */

namespace App\Support\Cuentas;

use RuntimeException;

/**
 * Un cambio que dejaría al sistema sin administrador general activo, o que
 * no se puede hacer sobre una cuenta en su estado actual.
 */
class CuentaProtegida extends RuntimeException {}
