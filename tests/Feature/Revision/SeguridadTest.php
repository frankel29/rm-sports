<?php

/*
 * Archivo: tests/Feature/Revision/SeguridadTest.php
 *
 * Revisión 2: permisos por rol y línea en el servidor. Recorre todas las
 * páginas con cada cuenta y prueba a escribir direcciones, llamar acciones y
 * cambiar datos de la otra línea.
 */

use App\Domain\Catalogo\Models\Colegio;
use App\Domain\Catalogo\Models\Modelo;
use App\Domain\Materiales\Models\Material;
use App\Domain\Materiales\Models\Proveedor;
use App\Enums\RolUsuario;
use App\Filament\Auth\MiPerfil;
use App\Filament\Pages\Inventario;
use App\Filament\Resources\Colegios\Pages\EditColegio;
use App\Filament\Resources\Colegios\Pages\ListColegios;
use App\Filament\Resources\Kits\Pages\EditKit;
use App\Filament\Resources\Materials\Pages\EditMaterial;
use App\Filament\Resources\Modelos\Pages\EditModelo;
use App\Filament\Resources\Modelos\Pages\ListModelos;
use App\Filament\Resources\Prendas\Pages\EditPrenda;
use App\Filament\Resources\Skus\Pages\EditSku;
use App\Filament\Resources\Tallas\Pages\EditTalla;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Vender\Pages\Vender;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Feature\Revision\Escenario;

pest()->group('revision');
uses(Escenario::class);

beforeEach(function () {
    $this->montar();
    $this->deRm = $this->producto('Chompa', $this->rm);
    $this->deGl = $this->producto('Saco', $this->gl, 'COMPRADO');
    $this->skuRm = $this->sku($this->deRm, '34', 20, 5);
    $this->skuGl = $this->sku($this->deGl, '40', 25, 5);
    $this->kitRm = $this->conjunto('Interior', $this->rm, [$this->deRm, $this->deGl]);
    $this->materialGl = Material::query()->create(['nombre' => 'Lana', 'tipo' => 'TELA', 'unidad' => 'KG', 'responsable_id' => $this->gl->id]);
    $this->proveedorGl = Proveedor::query()->create(['nombre' => 'Lanas Paz', 'responsable_id' => $this->gl->id]);
    $this->todas = [
        '/admin/inventario', '/admin/colegios', '/admin/colegios/create', '/admin/prendas', '/admin/prendas/create', '/admin/tallas', '/admin/tallas/create',
        '/admin/productos', '/admin/productos/create', '/admin/skus', '/admin/skus/create', '/admin/conjuntos', '/admin/conjuntos/en-fundas-separadas/create',
        '/admin/materials', '/admin/materials/create', '/admin/proveedors', '/admin/proveedors/create', '/admin/tarifa-mano-obras', '/admin/tarifa-mano-obras/create',
        '/admin/gasto-mensuals', '/admin/gasto-mensuals/create', '/admin/profile',
        "/admin/colegios/{$this->colegio->id}/edit", "/admin/prendas/{$this->deRm->prenda_id}/edit", "/admin/tallas/{$this->skuRm->talla_id}/edit",
        "/admin/productos/{$this->deRm->id}/edit", "/admin/skus/{$this->skuRm->id}/edit",
    ];
    $this->soloGeneral = ['/admin/users', '/admin/users/create', "/admin/users/{$this->vendedor->id}/edit", '/admin/responsables', '/admin/responsables/create',
        "/admin/responsables/{$this->rm->id}/edit", '/admin/configuracion-ivas', '/admin/configuracion-ivas/create', '/admin/importar-plantilla'];
    $this->deLaOtra = ["/admin/productos/{$this->deGl->id}/edit", "/admin/skus/{$this->skuGl->id}/edit", "/admin/materials/{$this->materialGl->id}/edit", "/admin/proveedors/{$this->proveedorGl->id}/edit"];
});

it('el administrador general abre todas las páginas, también las de editar', function () {
    foreach ([...$this->todas, ...$this->soloGeneral, ...$this->deLaOtra] as $ruta) {
        expect($this->actingAs($this->general)->get($ruta)->status())->toBe(200, $ruta);
    }
});

it('LIN-07: el administrador RM abre lo suyo, y ni lo general ni lo de GL escribiendo la dirección', function () {
    foreach ($this->todas as $ruta) {
        expect($this->actingAs($this->adminRm)->get($ruta)->status())->toBe(200, $ruta);
    }
    foreach ([...$this->soloGeneral, ...$this->deLaOtra] as $ruta) {
        expect($this->actingAs($this->adminRm)->get($ruta)->status())->toBeIn([403, 404], $ruta);
    }
});

it('el administrador GL no abre el conjunto ni los productos de RM', function () {
    $rutas = ["/admin/productos/{$this->deRm->id}/edit", "/admin/skus/{$this->skuRm->id}/edit", "/admin/conjuntos/en-fundas-separadas/{$this->kitRm->id}/edit"];
    foreach ([...$rutas, ...$this->soloGeneral] as $ruta) {
        expect($this->actingAs($this->adminGl)->get($ruta)->status())->toBeIn([403, 404], $ruta);
    }
});

it('vendedor y taller no abren ninguna página del panel', function () {
    foreach ([...$this->todas, ...$this->soloGeneral, ...$this->deLaOtra] as $ruta) {
        $this->actingAs($this->vendedor)->get($ruta)->assertRedirect('/vender');
        $this->app['auth']->forgetGuards();
        expect($this->actingAs($this->taller)->get($ruta)->status())->toBe(403, $ruta);
        $this->app['auth']->forgetGuards();
    }
});

it('sin entrar, todo pide ingresar', function () {
    foreach ([...$this->todas, ...$this->soloGeneral, '/vender'] as $ruta) {
        expect($this->get($ruta)->status())->toBe(302, $ruta);
    }
});

it('todas las pestañas cargan para el administrador RM y para el general', function (string $quien) {
    $paginas = [
        [EditModelo::class, $this->deRm], [EditSku::class, $this->skuRm], [EditKit::class, $this->kitRm],
        [EditModelo::class, $this->producto('Camisa', $this->rm, 'COMPRADO')],
        [EditMaterial::class, Material::query()->create(['nombre' => 'Jersey', 'tipo' => 'TELA', 'unidad' => 'M', 'responsable_id' => $this->rm->id])],
    ];
    $this->actingAs($this->{$quien});
    foreach ($paginas as [$pagina, $registro]) {
        foreach ($pagina::getResource()::getRelations() as $pestana) {
            if ($pestana::canViewForRecord($registro, $pagina)) {
                Livewire::test($pestana, ['ownerRecord' => $registro, 'pageClass' => $pagina])->assertSuccessful();
            }
        }
    }
})->with(['adminRm', 'general']);

it('las acciones de la lista de productos no sirven sobre un producto de la otra línea', function (string $accion) {
    $lista = Livewire::actingAs($this->adminRm)->test(ListModelos::class);
    try {
        $lista->call('mountAction', $accion, [], ['table' => true, 'recordKey' => (string) $this->deGl->id])
            ->call('callMountedAction');
    } catch (Throwable) {
    }

    expect(Modelo::query()->withoutGlobalScopes()->find($this->deGl->id))->not->toBeNull()
        ->and($this->stockDe($this->skuGl))->toBe(5.0)
        ->and($this->deGl->skus()->withoutGlobalScopes()->count())->toBe(1);
})->with(['precios', 'conteoInicial', 'generarSkus', 'delete']);

it('"Unir con…" oculto para un administrador de línea tampoco funciona llamándolo a mano', function () {
    $otro = Colegio::query()->create(['nombre' => 'La Salle']);
    $lista = Livewire::actingAs($this->adminRm)->test(ListColegios::class);
    try {
        $lista->call('mountAction', 'unir', [], ['table' => true, 'recordKey' => (string) $otro->id])
            ->set('mountedActions.0.data.destino_id', $this->colegio->id)
            ->call('callMountedAction');
    } catch (Throwable) {
    }

    expect($otro->fresh())->not->toBeNull();
});

it('un vendedor no puede usar las pantallas del panel por Livewire', function () {
    Livewire::actingAs($this->vendedor)->test(ListUsers::class)->assertForbidden();
});

it('Inventario ignora un producto o colegio de la otra línea forzado desde el navegador', function () {
    Livewire::actingAs($this->adminRm)->test(Inventario::class)
        ->set('colegioId', $this->colegio->id)->set('modo', 'contar')->set('modeloId', $this->deGl->id)
        ->set('cantidades', [$this->skuGl->id => '99'])->call('guardar');
    Livewire::actingAs($this->adminRm)->test(Inventario::class)
        ->set('colegioId', $this->colegio->id)->set('modo', 'contar')->set('modeloId', $this->deRm->id)
        ->set('cantidades', [$this->skuGl->id => '99'])->call('guardar');

    expect($this->stockDe($this->skuGl))->toBe(5.0);
});

it('desde Mi perfil nadie se cambia el rol, la línea ni el estado', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Livewire::actingAs($this->adminRm)->test(MiPerfil::class)
        ->set('data.roles', ['ADMIN'])->set('data.responsable_id', null)->set('data.email', 'otro@example.com')->set('data.name', 'Nombre nuevo')
        ->call('save');

    $yo = $this->adminRm->fresh();
    expect($yo->responsable_id)->toBe($this->rm->id)->and($yo->email)->toBe($this->adminRm->email)
        ->and($yo->roles)->toContain(RolUsuario::VENDEDOR);
});

it('un nombre con HTML se muestra como texto, no se ejecuta', function () {
    $malo = '<img src=x onerror=alert(1)>';
    $this->colegio->update(['nombre' => $malo]);
    $this->deRm->prenda->update(['nombre' => $malo]);

    foreach (['/admin/colegios', '/admin/productos', '/admin/prendas', '/admin/conjuntos', '/admin/inventario', "/admin/productos/{$this->deRm->id}/edit"] as $ruta) {
        expect($this->actingAs($this->general)->get($ruta)->getContent())->not->toContain($malo);
    }
    $html = Livewire::actingAs($this->vendedor)->test(Vender::class)->call('elegirColegio', $this->colegio->id)->html();
    expect($html)->not->toContain($malo);
});

it('un administrador de línea que edita una talla, colegio o prenda compartida ve el aviso y la página carga', function () {
    foreach ([[EditTalla::class, $this->skuGl->talla], [EditColegio::class, $this->colegio], [EditPrenda::class, $this->deGl->prenda]] as [$pagina, $registro]) {
        Livewire::actingAs($this->adminRm)->test($pagina, ['record' => $registro->getRouteKey()])->assertSuccessful()->assertNotified('Ojo: se comparte con la otra línea');
    }
});

it('ninguna lista del panel muestra a la familia las palabras SKU o modelo (regla 16)', function () {
    foreach ($this->todas as $ruta) {
        $texto = strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $this->actingAs($this->adminRm)->get($ruta)->getContent()));
        expect(preg_match('/\b(SKUs?|modelos?)\b/iu', $texto, $m))->toBe(0, $ruta.' muestra "'.($m[0] ?? '').'"');
    }
});
