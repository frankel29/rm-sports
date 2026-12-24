<?php

/*
 * Archivo: tests/Feature/Filament/PaginasRenderizanTest.php
 *
 * Tests de humo: todas las listas del panel cargan para un administrador y
 * cada rol entra solo donde le toca.
 */

use App\Domain\Catalogo\Models\Responsable;
use App\Enums\RolUsuario;
use App\Models\User;

it('carga todas las páginas de listado del panel para un administrador', function (string $ruta) {
    $admin = User::factory()->conRol(RolUsuario::ADMIN)->create();

    $this->actingAs($admin)
        ->get($ruta)
        ->assertSuccessful();
})->with([
    '/admin/inventario',
    '/admin/responsables',
    '/admin/colegios',
    '/admin/prendas',
    '/admin/tallas',
    '/admin/productos',
    '/admin/skus',
    '/admin/conjuntos',
    '/admin/configuracion-ivas',
    '/admin/proveedors',
    '/admin/materials',
    '/admin/tarifa-mano-obras',
    '/admin/gasto-mensuals',
    '/admin/users',
    '/admin/importar-plantilla',
    '/admin/responsables/create',
    '/admin/colegios/create',
    '/admin/prendas/create',
    '/admin/tallas/create',
    '/admin/productos/create',
    '/admin/skus/create',
    '/admin/conjuntos/en-fundas-separadas/create',
    '/admin/configuracion-ivas/create',
    '/admin/proveedors/create',
    '/admin/materials/create',
    '/admin/tarifa-mano-obras/create',
    '/admin/gasto-mensuals/create',
    '/admin/users/create',
]);

it('el vendedor no entra a la importación masiva ni a usuarios: vuelve a vender', function (string $ruta) {
    $vendedor = User::factory()->conRol(RolUsuario::VENDEDOR)->create();

    $this->actingAs($vendedor)
        ->get($ruta)
        ->assertRedirect('/vender');
})->with([
    '/admin/importar-plantilla',
    '/admin/users',
]);

it('el taller no entra al backoffice (usará el registro de lotes)', function () {
    $usuario = User::factory()->conRol(RolUsuario::TALLER)->create();

    $this->actingAs($usuario)->get('/admin/inventario')->assertForbidden();
});

it('un administrador de línea sí entra al backoffice', function () {
    $gl = Responsable::query()->create(['codigo' => 'GL', 'nombre' => 'GL']);
    $adminGl = User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => $gl->id]);

    $this->actingAs($adminGl)->get('/admin/productos')->assertSuccessful();
});

it('bloquea la gestión de usuarios a un administrador de línea (no general)', function () {
    $rm = Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
    $adminDeLinea = User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => $rm->id]);

    $this->actingAs($adminDeLinea)
        ->get('/admin/users')
        ->assertForbidden();
});

it('la importación de Excel ya no está en el menú, pero se conserva', function () {
    $this->actingAs(User::factory()->conRol(RolUsuario::ADMIN)->create());

    $this->get('/admin/inventario')->assertSuccessful()->assertDontSee('Importar hoja de precios');
    $this->get('/admin/importar-plantilla')->assertSuccessful();
});
