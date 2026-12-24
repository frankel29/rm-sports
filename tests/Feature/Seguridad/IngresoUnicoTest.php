<?php

/*
 * Archivo: tests/Feature/Seguridad/IngresoUnicoTest.php
 *
 * Tests del ingreso único: a dónde llega cada rol, redirección del vendedor,
 * página pendiente del admin, cabeceras de seguridad y correos únicos.
 */

use App\Enums\RolUsuario;
use App\Filament\Auth\Entrar;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(fn () => config(['cuentas.dos_pasos_admin_general' => false]));

function entrarComo(User $usuario, string $panel)
{
    Filament::setCurrentPanel(Filament::getPanel($panel));

    return Livewire::test(Entrar::class)
        ->fillForm(['email' => $usuario->email, 'password' => 'password'])
        ->call('authenticate');
}

it('el administrador entra por cualquiera de los dos ingresos y llega al panel', function (string $panel) {
    $admin = User::factory()->conRol(RolUsuario::ADMIN)->create(['password' => 'password']);

    entrarComo($admin, $panel)->assertRedirect('/admin');

    $this->assertAuthenticatedAs($admin);
})->with(['vender', 'admin']);

it('el vendedor entra por cualquiera de los dos ingresos y llega a vender', function (string $panel) {
    $vendedor = User::factory()->conRol(RolUsuario::VENDEDOR)->create(['password' => 'password']);

    entrarComo($vendedor, $panel)->assertRedirect('/vender');

    $this->assertAuthenticatedAs($vendedor);
})->with(['vender', 'admin']);

it('el taller todavía no tiene pantalla: no puede entrar', function () {
    $taller = User::factory()->conRol(RolUsuario::TALLER)->create(['password' => 'password']);

    entrarComo($taller, 'vender')->assertHasFormErrors(['email']);

    $this->assertGuest();
});

it('un vendedor que abre la administración vuelve a la pantalla de venta en vez de ver un error', function (string $ruta) {
    $this->actingAs(User::factory()->conRol(RolUsuario::VENDEDOR)->create())
        ->get($ruta)
        ->assertRedirect('/vender');
})->with(['/admin/inventario', '/admin/productos']);

it('quien no ha entrado va al ingreso', function () {
    $this->get('/')->assertRedirect('/vender');
    $this->get('/vender')->assertRedirect('/vender/login');
    $this->get('/vender/login')->assertSuccessful()->assertSee('Entrar');
});

it('el administrador que entra desde la entrada general llega al panel, no a vender', function () {
    $admin = User::factory()->conRol(RolUsuario::ADMIN)->create(['password' => 'password']);
    session()->put('url.intended', url('/vender'));

    entrarComo($admin, 'vender')->assertRedirect('/admin');
});

it('el administrador vuelve a la página del panel que intentaba abrir', function () {
    $admin = User::factory()->conRol(RolUsuario::ADMIN)->create(['password' => 'password']);
    session()->put('url.intended', url('/admin/productos'));

    entrarComo($admin, 'admin')->assertRedirect('/admin/productos');
});

it('envía cabeceras de seguridad en todas las páginas', function () {
    $this->get('/vender/login')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('no acepta correos repetidos al crear usuarios', function () {
    $this->actingAs(User::factory()->conRol(RolUsuario::ADMIN)->create(['email' => 'ya@existe.test']));

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Prima', 'email' => 'ya@existe.test', 'roles' => ['VENDEDOR']])
        ->call('create')
        ->assertHasFormErrors(['email' => 'unique']);
});
