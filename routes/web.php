<?php

use Illuminate\Support\Facades\Route;

// Los vendedores entran directo a la pantalla de venta; los administradores, al panel.
Route::get('/', fn () => redirect(auth()->user()?->esAdmin() ? '/admin' : '/vender'));
