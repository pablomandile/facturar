<?php

use App\Enums\Arca\Ambiente;
use App\Enums\EstadoComprobante;
use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\Emisor;
use App\Models\PuntoDeVenta;
use App\Models\User;
use App\Services\Arca\RelojFiscal;
use App\Services\ExportadorDeDatos;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Las estadísticas de uso del panel de administración: cantidades y
 * actividad, nunca importes ni a quién se factura (lo promete la política de
 * privacidad).
 */

/** Un punto de venta del ambiente, y facturas autorizadas en él. */
function facturasAutorizadas(Emisor $emisor, int $cantidad, ?Ambiente $ambiente = null, ?string $fecha = null, array $extra = []): void
{
    $ambiente ??= $emisor->ambiente;
    $punto = PuntoDeVenta::query()->where('emisor_id', $emisor->id)->where('ambiente', $ambiente->value)->first()
        ?? PuntoDeVenta::factory()->create(['emisor_id' => $emisor->id, 'ambiente' => $ambiente, 'numero' => 1]);
    $ultimo = (int) Comprobante::query()->where('punto_de_venta_id', $punto->id)->max('numero');

    foreach (range(1, $cantidad) as $i) {
        Comprobante::factory()->paraPunto($punto)->autorizado($ultimo + $i)->create([
            'fecha_emision' => $fecha ?? (new RelojFiscal)->hoy()->toDateString(),
            ...$extra,
        ]);
    }
}

describe('la actividad', function () {
    it('anota el último uso como mucho cada 15 minutos, sin tocar updated_at', function () {
        $this->travelTo(now()->startOfMinute());
        $usuario = User::factory()->create(['updated_at' => now()->subYear()]);

        $this->actingAs($usuario)->get(route('dashboard'));
        expect($usuario->fresh()->ultima_actividad_en->equalTo(now()))->toBeTrue()
            ->and($usuario->fresh()->updated_at->lt(now()->subMonth()))->toBeTrue();

        $this->travel(10)->minutes();
        $this->actingAs($usuario->fresh())->get(route('dashboard'));
        expect($usuario->fresh()->ultima_actividad_en->equalTo(now()->subMinutes(10)))->toBeTrue();

        $this->travel(6)->minutes();
        $this->actingAs($usuario->fresh())->get(route('dashboard'));
        expect($usuario->fresh()->ultima_actividad_en->equalTo(now()))->toBeTrue();
    });

    it('entra en la descarga de datos', function () {
        expect(app(ExportadorDeDatos::class)->datos(User::factory()->create())['cuenta'])
            ->toHaveKey('ultima_actividad_en');
    });
});

describe('el resumen del panel', function () {
    it('cuenta cuentas, actividad y facturas del mes por ambiente', function () {
        $admin = User::factory()->admin()->create();
        User::factory()->sinAutorizar()->create();
        User::factory()->create()->forceFill(['ultima_actividad_en' => now()->subDays(40)])->save();

        $real = Emisor::factory()->enProduccion()->create();
        facturasAutorizadas($real, 3);
        // Del mes pasado: no cuenta en el mes.
        facturasAutorizadas($real, 1, fecha: (new RelojFiscal)->hoy()->subMonthNoOverflow()->startOfMonth()->toDateString());
        $prueba = Emisor::factory()->create();
        facturasAutorizadas($prueba, 2);

        $this->actingAs($admin)->get(route('admin.usuarios.index', ['filtro' => 'todas']))
            ->assertInertia(fn (Assert $p) => $p
                ->where('resumen.cuentas', 5)
                ->where('resumen.pendientes', 1)
                // El admin, que acaba de entrar.
                ->where('resumen.activas', 1)
                ->where('resumen.en_produccion', 1)
                ->where('resumen.facturas_del_mes', 3)
                ->where('resumen.facturando_este_mes', 1)
                ->where('resumen.facturas_de_prueba_del_mes', 2));
    });

    it('cada fila trae cuántas facturas autorizó y cuántas en el mes', function () {
        $admin = User::factory()->admin()->create();
        $emisor = Emisor::factory()->create();
        facturasAutorizadas($emisor, 2);
        facturasAutorizadas($emisor, 1, fecha: (new RelojFiscal)->hoy()->subMonthsNoOverflow(2)->toDateString());

        $this->actingAs($admin)->get(route('admin.usuarios.index', ['filtro' => 'todas', 'q' => $emisor->usuario->email]))
            ->assertInertia(fn (Assert $p) => $p
                ->has('usuarios.data', 1)
                ->where('usuarios.data.0.uso.facturas', 3)
                ->where('usuarios.data.0.uso.facturas_del_mes', 2)
                ->whereType('usuarios.data.0.uso.ultima_factura_en', 'string'));
    });
});

describe('el detalle de una cuenta', function () {
    it('es solo para administradores', function () {
        $otra = User::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('admin.usuarios.show', $otra))
            ->assertForbidden();
    });

    it('sin datos fiscales no tiene configuración ni uso', function () {
        $usuario = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usuarios.show', $usuario))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('admin/Usuario')
                ->where('estadisticas.configuracion', null)
                ->where('estadisticas.uso', null));
    });

    it('separa los comprobantes por ambiente y estado, y cuenta clientes y envíos', function () {
        $emisor = Emisor::factory()->enProduccion()->create();
        facturasAutorizadas($emisor, 2);
        facturasAutorizadas($emisor, 3, Ambiente::Homologacion);
        $punto = PuntoDeVenta::query()->where('emisor_id', $emisor->id)->where('ambiente', 'produccion')->firstOrFail();
        Comprobante::factory()->paraPunto($punto)->create(['estado' => EstadoComprobante::Rechazado]);
        Comprobante::factory()->paraPunto($punto)->create();
        Cliente::factory()->count(4)->create(['emisor_id' => $emisor->id]);
        $factura = Comprobante::query()->where('emisor_id', $emisor->id)->where('estado', 'autorizado')->firstOrFail();
        $factura->envios()->create(['destinatarios' => ['a@example.com'], 'con_copia' => false, 'texto' => 'Hola', 'enviado' => true]);
        $factura->envios()->create(['destinatarios' => ['a@example.com'], 'con_copia' => false, 'texto' => 'Hola', 'enviado' => false]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usuarios.show', $emisor->usuario))
            ->assertInertia(fn (Assert $p) => $p
                ->where('estadisticas.configuracion.en_produccion', true)
                ->where('estadisticas.configuracion.puntos_de_venta', 1)
                ->where('estadisticas.uso.comprobantes.0.clave', 'facturas')
                ->where('estadisticas.uso.comprobantes.0.produccion', 2)
                ->where('estadisticas.uso.comprobantes.0.homologacion', 3)
                ->where('estadisticas.uso.comprobantes.2.clave', 'con_problemas')
                ->where('estadisticas.uso.comprobantes.2.produccion', 1)
                ->where('estadisticas.uso.comprobantes.4.clave', 'borradores')
                ->where('estadisticas.uso.comprobantes.4.produccion', 1)
                ->where('estadisticas.uso.clientes', 4)
                ->where('estadisticas.uso.emails_enviados', 1)
                ->where('estadisticas.uso.emails_fallidos', 1));
    });

    it('arma los últimos 12 meses fiscales, con ceros, en el ambiente del emisor', function () {
        $hoy = (new RelojFiscal)->hoy();
        $emisor = Emisor::factory()->create();
        facturasAutorizadas($emisor, 2);
        facturasAutorizadas($emisor, 1, fecha: $hoy->subMonthsNoOverflow(3)->toDateString());
        // Fuera de la ventana.
        facturasAutorizadas($emisor, 1, fecha: $hoy->subMonthsNoOverflow(12)->toDateString());

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usuarios.show', $emisor->usuario))
            ->assertInertia(fn (Assert $p) => $p
                ->where('estadisticas.uso.por_mes.ambiente', Ambiente::Homologacion->etiqueta())
                ->has('estadisticas.uso.por_mes.meses', 12)
                ->where('estadisticas.uso.por_mes.meses.11', ['mes' => $hoy->format('Y-m'), 'cantidad' => 2])
                ->where('estadisticas.uso.por_mes.meses.8', ['mes' => $hoy->subMonthsNoOverflow(3)->format('Y-m'), 'cantidad' => 1])
                ->where('estadisticas.uso.por_mes.meses.0.cantidad', 0));
    });

    it('cuenta los pedidos a ARCA de los últimos 30 días y los que fallaron', function () {
        $emisor = Emisor::factory()->create();
        $llamada = fn (string $resultado, $cuando) => DB::table('llamadas_arca')->insert([
            'emisor_id' => $emisor->id, 'ambiente' => 'homologacion', 'servicio' => 'wsfe', 'metodo' => 'FEDummy',
            'resultado' => $resultado, 'duracion_ms' => 100, 'created_at' => $cuando,
        ]);
        $llamada('ok', now()->subDay());
        $llamada('timeout', now()->subDays(2));
        $llamada('ok', now()->subDays(45));

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.usuarios.show', $emisor->usuario))
            ->assertInertia(fn (Assert $p) => $p
                ->where('estadisticas.uso.llamadas_arca', 2)
                ->where('estadisticas.uso.llamadas_arca_con_error', 1));
    });
});

it('el administrador nunca ve importes ni a quién se factura', function () {
    $emisor = Emisor::factory()->enProduccion()->create();
    facturasAutorizadas($emisor, 1, extra: [
        'importe_neto' => 98765432,
        'importe_total' => 98765432,
        'receptor_nombre' => 'Receptor Reservado SA',
        'receptor_numero_documento' => '30712345671',
    ]);
    $admin = User::factory()->admin()->create();

    foreach ([
        route('admin.usuarios.index', ['filtro' => 'todas']),
        route('admin.usuarios.show', $emisor->usuario),
    ] as $url) {
        $cuerpo = $this->actingAs($admin)->get($url)->assertOk()->getContent();

        expect($cuerpo)->not->toContain('98765432')
            ->and($cuerpo)->not->toContain('987654,32')
            ->and($cuerpo)->not->toContain('987.654,32')
            ->and($cuerpo)->not->toContain('Receptor Reservado')
            ->and($cuerpo)->not->toContain('30712345671');
    }
});
