@extends('cuenta.layout')

@section('contenido')
    <h1>{{ $titulo }}</h1>
    <p>{{ $mensaje }}</p>
    @if ($mostrarIngreso)
        <a class="boton" href="{{ url('/vender/login') }}">Ir al ingreso</a>
    @endif
@endsection
