<?php

use App\Http\Controllers\CuentaController;
use Illuminate\Support\Facades\Route;

// Los vendedores entran directo a la pantalla de venta; los administradores, al panel.
Route::get('/', fn () => redirect(auth()->user()?->esAdmin() ? '/admin' : '/vender'));

// Enlaces que llegan al correo: firmados, con vencimiento y límite de intentos.
Route::middleware(['signed', 'throttle:10,1'])->prefix('cuenta')->name('cuenta.')->group(function () {
    Route::get('confirmar/{user}/{hash}', [CuentaController::class, 'confirmar'])->name('confirmar');
    Route::get('crear-contrasena/{user}/{hash}', [CuentaController::class, 'formularioContrasena'])->name('crear-contrasena');
    Route::post('crear-contrasena/{user}/{hash}', [CuentaController::class, 'guardarContrasena']);
});
