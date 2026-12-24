{{--
    Archivo: resources/views/cuenta/mensaje.blade.php

    Página de mensaje tras un enlace de correo (correo confirmado, contraseña
    guardada, enlace ya usado), con botón para entrar si corresponde.
--}}
@extends('cuenta.layout')

@section('contenido')
    <h1>{{ $titulo }}</h1>
    <p>{{ $mensaje }}</p>
    @if ($mostrarIngreso)
        <a class="boton" href="{{ url('/vender/login') }}">Ir al ingreso</a>
    @endif
@endsection
