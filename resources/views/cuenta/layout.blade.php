{{--
    Archivo: resources/views/cuenta/layout.blade.php

    Plantilla simple (sin Filament) para las páginas de los enlaces de correo.
--}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titulo ?? 'Mi cuenta' }} · RM Sports</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f4f4f5; font-family: system-ui, sans-serif; color: #18181b; }
        .tarjeta { width: min(26rem, calc(100% - 2rem)); background: #fff; border-radius: 1rem; padding: 1.75rem; box-shadow: 0 1px 3px rgb(0 0 0 / .1); }
        h1 { font-size: 1.35rem; margin: 0 0 .75rem; }
        p { line-height: 1.5; margin: 0 0 1rem; }
        label { display: block; font-weight: 600; margin: 1rem 0 .35rem; }
        input { width: 100%; box-sizing: border-box; font-size: 1rem; padding: .7rem .8rem; border: 1px solid #d4d4d8; border-radius: .5rem; }
        .ayuda { font-size: .85rem; color: #52525b; margin-top: .35rem; }
        .error { color: #dc2626; font-size: .9rem; margin-top: .35rem; }
        .boton { display: block; width: 100%; box-sizing: border-box; margin-top: 1.25rem; padding: .8rem; border: 0; border-radius: .5rem; background: #f59e0b; color: #fff; font-size: 1rem; font-weight: 700; text-align: center; text-decoration: none; cursor: pointer; }
    </style>
</head>
<body>
    <main class="tarjeta">
        @yield('contenido')
    </main>
</body>
</html>
