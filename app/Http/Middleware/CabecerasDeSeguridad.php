<?php

/*
 * Archivo: app/Http/Middleware/CabecerasDeSeguridad.php
 *
 * Middleware global (bootstrap/app.php) que agrega cabeceras de seguridad a
 * todas las respuestas: sin marcos de otros sitios, sin adivinar tipos de
 * archivo, referer limitado, sin cámara/micrófono/ubicación y, con HTTPS,
 * HSTS de un año.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras básicas para que otra página no pueda meter el sistema en un
 * marco (clickjacking), ni el navegador adivine tipos de archivo, ni se
 * filtren direcciones internas a otros sitios. En producción (HTTPS) además
 * obliga a usar siempre HTTPS.
 */
class CabecerasDeSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        $respuesta->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $respuesta->headers->set('X-Content-Type-Options', 'nosniff');
        $respuesta->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $respuesta->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->isSecure()) {
            $respuesta->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $respuesta;
    }
}
