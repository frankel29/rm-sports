<?php

/*
 * Archivo: config/cuentas.php
 *
 * Configuración de cuentas: dos pasos por correo para el administrador general
 * (DOS_PASOS_ADMIN_GENERAL; apagarlo solo en emergencias), horas que valen los
 * enlaces de invitación y de confirmación, y días tras los que se borran los
 * registros sin confirmar.
 */

return [
    // El administrador general entra con un código que le llega al correo.
    // Solo para emergencias (el correo no llega): DOS_PASOS_ADMIN_GENERAL=false.
    'dos_pasos_admin_general' => (bool) env('DOS_PASOS_ADMIN_GENERAL', true),

    // Cuánto vale el enlace "Crea tu contraseña" de una cuenta creada por el administrador.
    'horas_invitacion' => 72,

    // Cuánto vale el enlace para confirmar el correo al registrarse.
    'horas_confirmar_correo' => 48,

    // Registros que nunca confirmaron su correo se borran después de estos días.
    'dias_pendiente_sin_confirmar' => 7,
];
