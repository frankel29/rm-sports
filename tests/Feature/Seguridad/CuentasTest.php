<?php

/*
 * Archivo: tests/Feature/Seguridad/CuentasTest.php
 *
 * Tests de cuentas: estados, registro con aprobación, invitación sin
 * contraseña, olvido de contraseña, último administrador general protegido,
 * dos pasos por correo y seeders bloqueados en producción.
 */

use App\Enums\EstadoCuenta;
use App\Enums\RolUsuario;
use App\Filament\Auth\CrearCuenta;
use App\Filament\Auth\Entrar;
use App\Filament\Auth\OlvideContrasena;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Notifications\Cuentas\ConfirmarCorreo;
use App\Notifications\Cuentas\CrearContrasena;
use App\Notifications\Cuentas\CuentaAprobada;
use App\Notifications\Cuentas\CuentaPorAprobar;
use App\Notifications\Cuentas\YaTieneCuenta;
use App\Support\Cuentas\CuentaProtegida;
use App\Support\Cuentas\GestionCuentas;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UsuariosDemoSeeder;
use Filament\Auth\MultiFactor\Email\Notifications\VerifyEmailAuthentication;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    Filament::setCurrentPanel(Filament::getPanel('vender'));
    $this->admin = User::factory()->conRol(RolUsuario::ADMIN)->create();
});

function intentarEntrar(string $correo, string $contrasena = 'password')
{
    Filament::setCurrentPanel(Filament::getPanel('vender'));

    return Livewire::test(Entrar::class)
        ->fillForm(['email' => $correo, 'password' => $contrasena])
        ->call('authenticate');
}

function enlaceFirmado(string $ruta, User $user, int $horas = 1): string
{
    return URL::temporarySignedRoute($ruta, now()->addHours($horas), [
        'user' => $user->getKey(),
        'hash' => sha1($user->email),
    ]);
}

describe('estado de la cuenta', function () {
    it('una cuenta pendiente no entra y se le explica por qué', function () {
        $pendiente = User::factory()->pendiente()->create();

        intentarEntrar($pendiente->email)
            ->assertHasFormErrors(['email'])
            ->assertSee('esperando que el administrador la apruebe');

        $this->assertGuest();
    });

    it('una cuenta inactiva no entra', function () {
        $inactiva = User::factory()->inactiva()->create();

        intentarEntrar($inactiva->email)->assertSee('desactivada');

        $this->assertGuest();
    });

    it('con la contraseña equivocada no revela el estado de la cuenta', function () {
        $pendiente = User::factory()->pendiente()->create();

        intentarEntrar($pendiente->email, 'otra-cosa')
            ->assertHasFormErrors(['email'])
            ->assertDontSee('aprobe');
    });

    it('desactivar cierra sus sesiones y la saca en la siguiente página', function () {
        $vendedora = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $vendedora->id, 'payload' => '', 'last_activity' => time()]);

        app(GestionCuentas::class)->desactivar($vendedora, $this->admin);

        expect($vendedora->fresh()->estado)->toBe(EstadoCuenta::INACTIVA)
            ->and(DB::table('sessions')->where('user_id', $vendedora->id)->exists())->toBeFalse();

        $this->actingAs($vendedora->fresh())->get('/vender')->assertForbidden();
    });

    it('nadie se desactiva a sí mismo', function () {
        app(GestionCuentas::class)->desactivar($this->admin, $this->admin);
    })->throws(CuentaProtegida::class);

    it('una cuenta desactivada conserva sus registros y se puede reactivar', function () {
        $vendedora = User::factory()->create();
        $cuentas = app(GestionCuentas::class);

        $cuentas->desactivar($vendedora, $this->admin);
        $cuentas->reactivar($vendedora->fresh());

        expect($vendedora->fresh()->estaActiva())->toBeTrue();
    });

    it('la lista de usuarios no tiene botón de borrar', function () {
        $vendedora = User::factory()->create();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListUsers::class)
            ->assertTableActionDoesNotExist('delete')
            ->assertTableActionVisible('desactivar', $vendedora)
            ->assertTableActionHidden('desactivar', $this->admin);
    });
});

describe('crear cuenta desde el ingreso', function () {
    it('queda pendiente, sin roles, sin entrar, y le llega el correo para confirmar', function () {
        Livewire::test(CrearCuenta::class)
            ->fillForm(['name' => 'Tía Rosa', 'email' => 'Rosa@Correo.test', 'password' => 'clave1234', 'passwordConfirmation' => 'clave1234'])
            ->call('register')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $rosa = User::query()->where('email', 'rosa@correo.test')->sole();

        expect($rosa->estado)->toBe(EstadoCuenta::PENDIENTE)
            ->and($rosa->roles)->toBeEmpty()
            ->and($rosa->hasVerifiedEmail())->toBeFalse()
            ->and($rosa->password)->not->toBe('clave1234');

        $this->assertGuest();
        Notification::assertSentTo($rosa, ConfirmarCorreo::class);
    });

    it('con un correo que ya existe muestra lo mismo y solo avisa al dueño', function () {
        $existente = User::factory()->create(['email' => 'ya@existe.test']);

        Livewire::test(CrearCuenta::class)
            ->fillForm(['name' => 'Alguien', 'email' => 'ya@existe.test', 'password' => 'clave1234', 'passwordConfirmation' => 'clave1234'])
            ->call('register')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        expect(User::query()->where('email', 'ya@existe.test')->count())->toBe(1)
            ->and($existente->fresh()->estado)->toBe(EstadoCuenta::ACTIVA);
        Notification::assertSentTo($existente, YaTieneCuenta::class);
    });

    it('no acepta contraseñas débiles', function () {
        Livewire::test(CrearCuenta::class)
            ->fillForm(['name' => 'Primo', 'email' => 'primo@correo.test', 'password' => '1234', 'passwordConfirmation' => '1234'])
            ->call('register')
            ->assertHasFormErrors(['password']);
    });

    it('confirmar el correo avisa al administrador general', function () {
        $pendiente = User::factory()->pendiente()->unverified()->create();

        $this->get(enlaceFirmado('cuenta.confirmar', $pendiente))
            ->assertOk()
            ->assertSee('el administrador revisará tu cuenta');

        expect($pendiente->fresh()->hasVerifiedEmail())->toBeTrue();
        Notification::assertSentTo($this->admin, CuentaPorAprobar::class);
    });

    it('un enlace alterado o vencido no sirve', function () {
        $pendiente = User::factory()->pendiente()->unverified()->create();

        $this->get(enlaceFirmado('cuenta.confirmar', $pendiente).'x')->assertForbidden();

        $vencido = enlaceFirmado('cuenta.confirmar', $pendiente);
        $this->travel(2)->hours();
        $this->get($vencido)->assertForbidden();

        expect($pendiente->fresh()->hasVerifiedEmail())->toBeFalse();
    });

    it('los registros que nunca confirmaron el correo se borran solos', function () {
        $viejo = User::factory()->pendiente()->unverified()->create(['created_at' => now()->subDays(8)]);
        $reciente = User::factory()->pendiente()->unverified()->create();

        app(GestionCuentas::class)->borrarRegistrosSinConfirmar();

        expect(User::query()->find($viejo->id))->toBeNull()
            ->and(User::query()->find($reciente->id))->not->toBeNull();
    });
});

describe('aprobar o rechazar', function () {
    beforeEach(function () {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    });

    it('el administrador general aprueba con roles y le llega el aviso', function () {
        $pendiente = User::factory()->pendiente()->create();

        Livewire::test(ListUsers::class, ['activeTab' => 'pendientes'])
            ->assertCanSeeTableRecords([$pendiente])
            ->callTableAction('aprobar', $pendiente, ['roles' => ['VENDEDOR', 'TALLER']])
            ->assertHasNoTableActionErrors();

        $pendiente->refresh();

        expect($pendiente->estaActiva())->toBeTrue()
            ->and($pendiente->tieneRol(RolUsuario::VENDEDOR))->toBeTrue()
            ->and($pendiente->tieneRol(RolUsuario::TALLER))->toBeTrue()
            ->and($pendiente->aprobado_por)->toBe($this->admin->id);
        Notification::assertSentTo($pendiente, CuentaAprobada::class);
    });

    it('no se aprueba a quien no confirmó su correo', function () {
        $pendiente = User::factory()->pendiente()->unverified()->create();

        app(GestionCuentas::class)->aprobar($pendiente, ['VENDEDOR'], null, $this->admin);
    })->throws(CuentaProtegida::class, 'confirmó su correo');

    it('rechazar borra la solicitud', function () {
        $pendiente = User::factory()->pendiente()->create();

        Livewire::test(ListUsers::class, ['activeTab' => 'pendientes'])
            ->callTableAction('rechazar', $pendiente);

        expect(User::query()->find($pendiente->id))->toBeNull();
    });

    it('una cuenta activa no se rechaza (se desactiva)', function () {
        app(GestionCuentas::class)->rechazar(User::factory()->create());
    })->throws(CuentaProtegida::class);

    it('un administrador de línea no ve las cuentas', function () {
        $rm = App\Domain\Catalogo\Models\Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);

        $this->actingAs(User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => $rm->id]))
            ->get('/admin/users')
            ->assertForbidden();
    });
});

describe('cuenta creada por el administrador', function () {
    beforeEach(function () {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    });

    it('se crea sin contraseña y a la persona le llega el enlace para elegirla', function () {
        Livewire::test(CreateUser::class)
            ->assertFormFieldDoesNotExist('password')
            ->fillForm(['name' => 'Mamá', 'email' => 'mama@correo.test', 'roles' => ['ADMIN']])
            ->call('create')
            ->assertHasNoFormErrors();

        $mama = User::query()->where('email', 'mama@correo.test')->sole();

        expect($mama->password)->toBeNull()
            ->and($mama->estaActiva())->toBeTrue()
            ->and($mama->esAdminGeneral())->toBeTrue();
        Notification::assertSentTo($mama, CrearContrasena::class);
    });

    it('el enlace sirve una sola vez y deja la cuenta lista para entrar', function () {
        $mama = app(GestionCuentas::class)->crear('Mamá', 'mama@correo.test', ['VENDEDOR'], null, $this->admin);
        $enlace = enlaceFirmado('cuenta.crear-contrasena', $mama, 72);
        auth()->logout();

        $this->get($enlace)->assertOk()->assertSee('Elige la contraseña');
        $this->post($enlace, ['password' => 'mi-clave-99', 'password_confirmation' => 'mi-clave-99'])
            ->assertOk()
            ->assertSee('Contraseña guardada');

        expect($mama->fresh()->hasVerifiedEmail())->toBeTrue();
        intentarEntrar('mama@correo.test', 'mi-clave-99')->assertRedirect('/vender');

        auth()->logout();
        $this->post($enlace, ['password' => 'otra-clave-1', 'password_confirmation' => 'otra-clave-1'])
            ->assertSee('ya se usó');
        intentarEntrar('mama@correo.test', 'mi-clave-99')->assertRedirect('/vender');
    });

    it('sin contraseña elegida no se puede entrar', function () {
        $mama = app(GestionCuentas::class)->crear('Mamá', 'mama@correo.test', ['VENDEDOR'], null, $this->admin);
        auth()->logout();

        intentarEntrar($mama->email, 'algo1234')->assertHasFormErrors(['email']);
        $this->assertGuest();
    });
});

describe('olvidé mi contraseña', function () {
    it('responde lo mismo exista o no la cuenta, y solo envía a cuentas activas', function () {
        $activa = User::factory()->create(['email' => 'activa@correo.test']);
        $inactiva = User::factory()->inactiva()->create(['email' => 'inactiva@correo.test']);

        foreach (['activa@correo.test', 'inactiva@correo.test', 'nadie@correo.test'] as $correo) {
            Livewire::test(OlvideContrasena::class)
                ->fillForm(['email' => $correo])
                ->call('request')
                ->assertNotified(__('passwords.sent'));

            $this->travel(2)->minutes(); // límite de 2 pedidos por minuto
        }

        Notification::assertSentTo($activa, ResetPassword::class);
        Notification::assertNotSentTo($inactiva, ResetPassword::class);
    });

    it('el ingreso muestra los enlaces para crear cuenta y recuperar la contraseña', function () {
        $this->get('/vender/login')
            ->assertSee('/vender/register', false)
            ->assertSee('/vender/password-reset/request', false);
    });
});

describe('administrador general protegido', function () {
    it('al último administrador general no se le quita el rol ni se le pone línea', function (array $cambio) {
        $this->admin->forceFill($cambio)->save();
    })->with([
        'sin rol de administrador' => [['roles' => ['VENDEDOR']]],
        'inactivo' => [['estado' => 'INACTIVA']],
    ])->throws(CuentaProtegida::class);

    it('al último administrador general no se le asigna línea', function () {
        $rm = App\Domain\Catalogo\Models\Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);

        $this->admin->update(['responsable_id' => $rm->id]);
    })->throws(CuentaProtegida::class);

    it('el último administrador general no se borra', function () {
        $this->admin->delete();
    })->throws(CuentaProtegida::class);

    it('con otro administrador general activo sí se puede', function () {
        User::factory()->conRol(RolUsuario::ADMIN)->create();

        $this->admin->update(['roles' => ['VENDEDOR']]);

        expect($this->admin->fresh()->esAdmin())->toBeFalse();
    });

    it('en el formulario se ve como error, no como pantalla rota', function () {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(EditUser::class, ['record' => $this->admin->getRouteKey()])
            ->fillForm(['roles' => ['VENDEDOR']])
            ->call('save')
            ->assertHasFormErrors(['roles']);

        expect($this->admin->fresh()->esAdmin())->toBeTrue();
    });
});

describe('verificación en dos pasos', function () {
    beforeEach(fn () => config(['cuentas.dos_pasos_admin_general' => true]));

    it('el administrador general recibe un código y no entra sin él', function () {
        $admin = User::factory()->conRol(RolUsuario::ADMIN)->create(['password' => 'password']);

        $pagina = intentarEntrar($admin->email)->assertNoRedirect();

        $this->assertGuest();

        $codigo = null;
        Notification::assertSentTo($admin, VerifyEmailAuthentication::class, function ($n) use (&$codigo) {
            $codigo = $n->code;

            return true;
        });

        $pagina->set('data.multiFactor.email_code.code', '000000')
            ->call('authenticate');
        $this->assertGuest();

        $pagina->set('data.multiFactor.email_code.code', $codigo)
            ->call('authenticate')
            ->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
    });

    it('vendedores y administradores de línea entran sin código', function () {
        $rm = App\Domain\Catalogo\Models\Responsable::query()->create(['codigo' => 'RM', 'nombre' => 'RM']);
        $adminRm = User::factory()->conRol(RolUsuario::ADMIN)->create(['responsable_id' => $rm->id]);

        intentarEntrar($adminRm->email)->assertRedirect('/admin');
        Notification::assertNothingSentTo($adminRm);
    });
});

describe('varios roles', function () {
    it('vendedora y taller a la vez vende pero no administra', function () {
        $user = User::factory()->conRol(RolUsuario::VENDEDOR, RolUsuario::TALLER)->create();

        expect($user->puedeVender())->toBeTrue()
            ->and($user->esAdmin())->toBeFalse();

        intentarEntrar($user->email)->assertRedirect('/vender');
    });
});

describe('datos de ejemplo', function () {
    it('los seeders de ejemplo no corren en producción', function () {
        app()->detectEnvironment(fn () => 'production');

        (new UsuariosDemoSeeder)->__invoke();
    })->throws(RuntimeException::class, 'no corre en producción');

    it('en producción el seeder general solo crea las líneas', function () {
        app()->detectEnvironment(fn () => 'production');

        $antes = User::query()->count();
        (new DatabaseSeeder)->setContainer(app())->__invoke();

        expect(User::query()->count())->toBe($antes)
            ->and(App\Domain\Catalogo\Models\Responsable::query()->pluck('codigo')->sort()->values()->all())->toBe(['GL', 'RM']);
    });
});
