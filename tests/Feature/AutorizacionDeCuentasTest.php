<?php

use App\Http\Middleware\RequiereAutorizacion;
use App\Models\Emisor;
use App\Models\User;
use App\Notifications\CuentaAutorizada;
use App\Notifications\CuentaNuevaPendiente;
use App\Services\ExportadorDeDatos;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Las cuentas nuevas nacen pendientes y no usan la app hasta que un
 * administrador las autoriza. El middleware RequiereAutorizacion las frena;
 * el panel de /admin/usuarios las autoriza o les quita la autorización.
 */

describe('la cuenta pendiente', function () {
    it('se registra sin autorizar y avisa a los administradores', function () {
        Notification::fake();
        $admin = User::factory()->admin()->create();

        $this->post(route('register.store'), [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terminos' => '1',
        ])->assertSessionHasNoErrors();

        $ana = User::where('email', 'ana@example.com')->firstOrFail();
        expect($ana->autorizado_en)->toBeNull()
            ->and($ana->estaAutorizado())->toBeFalse();

        Notification::assertSentTo($admin, CuentaNuevaPendiente::class, fn ($n) => $n->cuenta->is($ana));
    });

    it('va a la pantalla de espera en vez de la app', function () {
        $usuario = User::factory()->sinAutorizar()->create();

        $this->actingAs($usuario)->get(route('dashboard'))->assertRedirect(route('cuenta.pendiente'));
        $this->actingAs($usuario)->get(route('emisor.edit'))->assertRedirect(route('cuenta.pendiente'));
        $this->actingAs($usuario)->put(route('emisor.update'), [])->assertRedirect(route('cuenta.pendiente'));

        $this->actingAs($usuario)->get(route('cuenta.pendiente'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('auth/CuentaPendiente')->where('email', $usuario->email));
    });

    it('un JSON pendiente recibe 403', function () {
        $this->actingAs(User::factory()->sinAutorizar()->create())
            ->getJson(route('dashboard'))
            ->assertForbidden();
    });

    it('sin el email verificado primero lo manda a verificarlo', function () {
        $this->actingAs(User::factory()->sinAutorizar()->unverified()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));
    });

    it('primero acepta los términos, después espera', function () {
        $this->actingAs(User::factory()->sinAutorizar()->sinAceptarTerminos()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('terminos.aceptar'));
    });

    it('puede cuidar su cuenta, llevarse sus datos y borrarla', function () {
        $usuario = User::factory()->sinAutorizar()->create();

        $this->actingAs($usuario)->get(route('profile.edit'))->assertOk();
        $this->actingAs($usuario)->get(route('appearance.edit'))->assertOk();
        $this->actingAs($usuario)->get(route('exportacion.datos'))->assertOk();
    });

    it('ya autorizada, la pantalla de espera la manda al panel', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('cuenta.pendiente'))
            ->assertRedirect(route('dashboard'));
    });

    it('un administrador nunca espera', function () {
        $this->actingAs(User::factory()->admin()->sinAutorizar()->create())
            ->get(route('dashboard'))
            ->assertOk();
    });

    it('las rutas con sesión que no piden autorización son exactamente las listadas', function () {
        $exentasConSesion = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($ruta) => collect($ruta->gatherMiddleware())->contains(fn ($m) => is_string($m) && Str::startsWith($m, 'auth')))
            ->map(fn ($ruta) => $ruta->getName())
            ->filter(fn (?string $nombre) => $nombre !== null && Str::is(RequiereAutorizacion::EXENTAS, $nombre))
            ->sort()
            ->values()
            ->all();

        expect($exentasConSesion)->toBe([
            'appearance.edit',
            'cuenta.pendiente',
            'exportacion.datos',
            'logout',
            'passkey.confirm',
            'passkey.confirm-options',
            'passkey.destroy',
            'passkey.registration-options',
            'passkey.store',
            'password.confirm',
            'password.confirm.store',
            'password.confirmation',
            'profile.destroy',
            'profile.edit',
            'profile.update',
            'security.edit',
            'terminos.aceptar',
            'terminos.aceptar.store',
            'two-factor.confirm',
            'two-factor.disable',
            'two-factor.enable',
            'two-factor.qr-code',
            'two-factor.recovery-codes',
            'two-factor.regenerate-recovery-codes',
            'two-factor.secret-key',
            'user-password.update',
            'verification.notice',
            'verification.send',
            'verification.verify',
        ]);
    });

    it('la fecha de autorización entra en la descarga de datos', function () {
        $usuario = User::factory()->create();

        expect(app(ExportadorDeDatos::class)->datos($usuario)['cuenta'])->toHaveKey('autorizada_en');
    });
});

describe('el panel de cuentas', function () {
    it('es solo para administradores', function () {
        $this->actingAs(User::factory()->create())->get(route('admin.usuarios.index'))->assertForbidden();

        $pendiente = User::factory()->sinAutorizar()->create();
        $this->actingAs(User::factory()->create())
            ->post(route('admin.usuarios.autorizar', $pendiente))
            ->assertForbidden();
        expect($pendiente->fresh()->autorizado_en)->toBeNull();
    });

    it('el menú muestra Administración solo a los administradores', function () {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertInertia(fn (Assert $p) => $p->where('auth.esAdmin', false));

        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
            ->assertInertia(fn (Assert $p) => $p->where('auth.esAdmin', true));
    });

    it('arranca en las pendientes, con sus datos fiscales si los cargó', function () {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['name' => 'Autorizada']);
        $pendiente = User::factory()->sinAutorizar()->create(['name' => 'Pendiente']);
        Emisor::factory()->create(['usuario_id' => $pendiente->id, 'razon_social' => 'Pendiente SRL']);

        $this->actingAs($admin)->get(route('admin.usuarios.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('admin/Usuarios')
                ->where('filtro', 'pendientes')
                ->where('pendientes', 1)
                ->has('usuarios.data', 1)
                ->where('usuarios.data.0.nombre', 'Pendiente')
                ->where('usuarios.data.0.autorizada', false)
                ->where('usuarios.data.0.emisor.razon_social', 'Pendiente SRL'));

        $this->actingAs($admin)->get(route('admin.usuarios.index', ['filtro' => 'todas']))
            ->assertInertia(fn (Assert $p) => $p->has('usuarios.data', 3));
    });

    it('sin cuentas pendientes arranca en todas, para que se vea el uso de cada una', function () {
        $admin = User::factory()->admin()->create();
        User::factory()->count(2)->create();

        $this->actingAs($admin)->get(route('admin.usuarios.index'))
            ->assertInertia(fn (Assert $p) => $p
                ->where('filtro', 'todas')
                ->has('usuarios.data', 3));
    });

    it('busca por nombre, email o CUIT', function () {
        $admin = User::factory()->admin()->create();
        User::factory()->sinAutorizar()->create(['name' => 'Ana', 'email' => 'ana@example.com']);
        $beto = User::factory()->sinAutorizar()->create(['name' => 'Beto', 'email' => 'beto@example.com']);
        Emisor::factory()->create(['usuario_id' => $beto->id, 'cuit' => '20111111112', 'razon_social' => 'Beto Servicios']);

        $this->actingAs($admin)->get(route('admin.usuarios.index', ['q' => 'ana']))
            ->assertInertia(fn (Assert $p) => $p->has('usuarios.data', 1)->where('usuarios.data.0.nombre', 'Ana'));

        $this->actingAs($admin)->get(route('admin.usuarios.index', ['q' => '20-11111111']))
            ->assertInertia(fn (Assert $p) => $p->has('usuarios.data', 1)->where('usuarios.data.0.nombre', 'Beto'));
    });

    it('autoriza una cuenta y le avisa por email', function () {
        Notification::fake();
        $pendiente = User::factory()->sinAutorizar()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.usuarios.autorizar', $pendiente))
            ->assertRedirect();

        expect($pendiente->fresh()->autorizado_en)->not->toBeNull();
        Notification::assertSentTo($pendiente, CuentaAutorizada::class);

        $this->actingAs($pendiente->fresh())->get(route('dashboard'))->assertOk();
    });

    it('con el SMTP caído la autoriza igual y avisa que no salió el email', function () {
        $pendiente = User::factory()->sinAutorizar()->create();
        $admin = User::factory()->admin()->create();
        Notification::shouldReceive('send')->andThrow(new RuntimeException('SMTP caído'));

        $this->actingAs($admin)
            ->post(route('admin.usuarios.autorizar', $pendiente))
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'warning');

        expect($pendiente->fresh()->autorizado_en)->not->toBeNull();
    });

    it('quita la autorización sin borrar nada', function () {
        $usuario = User::factory()->create();
        Emisor::factory()->create(['usuario_id' => $usuario->id]);

        $this->actingAs(User::factory()->admin()->create())
            ->delete(route('admin.usuarios.revocar', $usuario))
            ->assertRedirect();

        expect($usuario->fresh()->autorizado_en)->toBeNull()
            ->and($usuario->emisor()->exists())->toBeTrue();

        $this->actingAs($usuario->fresh())->get(route('dashboard'))->assertRedirect(route('cuenta.pendiente'));
    });

    it('a un administrador no se le quita la autorización', function () {
        $otro = User::factory()->admin()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->delete(route('admin.usuarios.revocar', $otro))
            ->assertForbidden();
    });
});

describe('usuarios:admin', function () {
    it('da y quita el rol, sin quitarle el acceso', function () {
        $usuario = User::factory()->sinAutorizar()->create(['email' => 'ana@example.com']);

        $this->artisan('usuarios:admin', ['email' => 'ana@example.com'])->assertSuccessful();
        expect($usuario->fresh()->es_admin)->toBeTrue();

        $this->artisan('usuarios:admin', ['email' => 'ana@example.com', '--quitar' => true])->assertSuccessful();
        expect($usuario->fresh()->es_admin)->toBeFalse()
            ->and($usuario->fresh()->estaAutorizado())->toBeTrue();
    });

    it('falla con un email que no existe', function () {
        $this->artisan('usuarios:admin', ['email' => 'nadie@example.com'])->assertFailed();
    });
});
