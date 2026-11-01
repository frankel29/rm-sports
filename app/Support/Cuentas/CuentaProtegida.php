<?php

namespace App\Support\Cuentas;

use RuntimeException;

/**
 * Un cambio que dejaría al sistema sin administrador general activo, o que
 * no se puede hacer sobre una cuenta en su estado actual.
 */
class CuentaProtegida extends RuntimeException {}
