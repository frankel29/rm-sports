{{--
    Archivo: resources/views/cuenta/crear-contrasena.blade.php

    Formulario "Crea tu contraseña" que se abre desde el correo de invitación
    (CuentaController). Usa cuenta/layout.
--}}
@extends('cuenta.layout', ['titulo' => 'Crea tu contraseña'])

@section('contenido')
    <h1>Hola, {{ $user->name }}</h1>
    <p>Elige la contraseña con la que vas a entrar. Nadie más la conoce, ni el administrador.</p>

    <form method="POST" action="{{ $accion }}">
        @csrf
        <label for="password">Contraseña nueva</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required autofocus>
        <div class="ayuda">Mínimo 8 caracteres, con letras y números.</div>
        @error('password') <div class="error">{{ $message }}</div> @enderror

        <label for="password_confirmation">Repite la contraseña</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>

        <button class="boton" type="submit">Guardar contraseña</button>
    </form>
@endsection
