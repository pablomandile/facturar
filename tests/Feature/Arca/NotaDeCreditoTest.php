<?php

use App\Enums\Arca\Ambiente;
use App\Enums\Arca\Concepto;
use App\Enums\Arca\TipoComprobante;
use App\Enums\EstadoComprobante;
use App\Exceptions\Arca\ComprobanteNoEmitible;
use App\Exceptions\Arca\EmisionBloqueada;
use App\Models\Certificado;
use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\Emisor;
use App\Models\PuntoDeVenta;
use App\Services\Arca\EmisorDeComprobantes;
use App\Services\Arca\RelojFiscal;
use App\Services\ArmadorDeComprobantes;
use App\Services\Facturas\GeneradorDePdf;
use App\Services\Facturas\TextoDelEmail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Arca\RespuestasArca;

beforeEach(function () {
    $this->arca = arcaFalso()->conTicket();
    $this->emisor = Emisor::factory()->create(['cuit' => '20111111112', 'razon_social' => 'Pablo Mandile']);
    Certificado::factory()->vigente()->for($this->emisor)->create();
    $this->punto = PuntoDeVenta::factory()->for($this->emisor)->create(['numero' => 3]);
    $this->actingAs($this->emisor->usuario);
});

/**
 * Una factura C autorizada, con sus ítems. La factory no le pone ítems a una
 * autorizada, así que nace en borrador y se autoriza después.
 */
function facturaAutorizada(array $estado = [], int $numero = 42): Comprobante
{
    $factura = Comprobante::factory()->paraPunto(test()->punto)->conTotal(150_000)->create([
        'fecha_emision' => (new RelojFiscal)->hoy()->subDays(3)->toDateString(),
        ...$estado,
    ]);

    $factura->forceFill([
        'estado' => EstadoComprobante::Autorizado,
        'numero' => $numero,
        'cae' => '76460000000042',
        'autorizado_en' => now(),
    ])->save();

    return $factura->fresh() ?? $factura;
}

function respondeArcaParaLaNota(int $ultimo = 0, string $resultado = 'A'): void
{
    test()->arca->wsfe
        ->responder('FECompUltimoAutorizado', RespuestasArca::ultimoAutorizado($ultimo, 3, 13))
        ->responder('FECAESolicitar', $resultado === 'A'
            ? RespuestasArca::cae(numero: $ultimo + 1, tipo: 13)
            : RespuestasArca::cae('R', observaciones: [[10063, 'Rechazada por prueba']], tipo: 13));
}

function laNota(): Comprobante
{
    return Comprobante::query()->where('tipo', TipoComprobante::NotaDeCreditoC->value)->sole();
}

describe('anular una factura', function () {
    it('emite una nota de crédito C por el total, asociada a la factura', function () {
        respondeArcaParaLaNota(ultimo: 4);
        $factura = facturaAutorizada();

        $this->post(route('comprobantes.anular', $factura))
            ->assertRedirect(route('comprobantes.show', laNota()));

        $nota = laNota();
        expect($nota)
            ->estado->toBe(EstadoComprobante::Autorizado)
            ->numero->toBe(5)
            ->comprobante_asociado_id->toBe($factura->id)
            ->importe_total->toBe(150_000)
            ->and($nota->items)->toHaveCount(1)
            ->and($nota->fecha_emision->toDateString())->toBe((new RelojFiscal)->hoy()->toDateString());

        // La numeración de las notas de crédito es otra que la de las facturas.
        expect($this->arca->wsfe->parametrosDe('FECompUltimoAutorizado')['CbteTipo'])->toBe(13);

        $pedido = $this->arca->wsfe->parametrosDe('FECAESolicitar')['FeCAEReq'];
        expect($pedido['FeCabReq'])->toBe(['CantReg' => 1, 'PtoVta' => 3, 'CbteTipo' => 13])
            ->and($pedido['FeDetReq']['FECAEDetRequest'][0]['CbtesAsoc'])->toBe(['CbteAsoc' => [[
                'Tipo' => 11,
                'PtoVta' => 3,
                'Nro' => 42,
                'Cuit' => '20111111112',
                'CbteFch' => (new RelojFiscal)->ymd($factura->fecha_emision),
            ]]]);
    });

    it('la factura queda anulada (sin cambiar de estado) y ya no se puede anular', function () {
        respondeArcaParaLaNota();
        $factura = facturaAutorizada();

        $this->post(route('comprobantes.anular', $factura));

        expect($factura->fresh()?->estado)->toBe(EstadoComprobante::Autorizado);

        $this->get(route('comprobantes.show', $factura))
            ->assertInertia(fn (Assert $p) => $p
                ->where('comprobante.anulada', true)
                ->where('comprobante.nota_de_credito.id', laNota()->id)
                ->where('puede.anular', false));

        $this->get(route('comprobantes.show', laNota()))
            ->assertInertia(fn (Assert $p) => $p
                ->where('comprobante.es_nota_de_credito', true)
                ->where('comprobante.asociado.etiqueta', 'Factura C 00003-00000042')
                ->where('puede.editar', false)
                ->where('puede.duplicar', false)
                ->where('puede.anular', false));

        $this->get(route('comprobantes.index'))
            ->assertInertia(fn (Assert $p) => $p
                ->where('comprobantes.data.0.tipo_corto', 'NC')
                ->where('comprobantes.data.1.anulada', true));

        $this->post(route('comprobantes.anular', $factura))->assertForbidden();
    });

    it('un rechazo no anula la factura, y volver a anular reintenta la misma nota', function () {
        respondeArcaParaLaNota(resultado: 'R');
        $factura = facturaAutorizada();

        $this->post(route('comprobantes.anular', $factura));

        expect(laNota()->estado)->toBe(EstadoComprobante::Rechazado);
        $this->get(route('comprobantes.show', $factura))
            ->assertInertia(fn (Assert $p) => $p
                ->where('comprobante.anulada', false)
                ->where('puede.anular', true));

        respondeArcaParaLaNota();
        $this->post(route('comprobantes.anular', $factura));

        expect(laNota()->estado)->toBe(EstadoComprobante::Autorizado);
    });

    it('borrar una nota rechazada libera la factura', function () {
        respondeArcaParaLaNota(resultado: 'R');
        $factura = facturaAutorizada();
        $this->post(route('comprobantes.anular', $factura));

        $this->delete(route('comprobantes.destroy', laNota()))->assertRedirect();

        expect(Comprobante::query()->where('tipo', 13)->count())->toBe(0);
        $this->get(route('comprobantes.show', $factura))
            ->assertInertia(fn (Assert $p) => $p
                ->where('comprobante.nota_de_credito', null)
                ->where('puede.anular', true));
    });

    it('no anula una factura sin autorizar ni una de otra cuenta', function () {
        $borrador = Comprobante::factory()->paraPunto($this->punto)->create();
        $ajena = Comprobante::factory()->autorizado(1)->create();

        $this->post(route('comprobantes.anular', $borrador))->assertForbidden();
        $this->post(route('comprobantes.anular', $ajena))->assertForbidden();
        $this->arca->wsfe->assertNoLlamo('FECAESolicitar');
    });

    it('una nota de crédito no se edita ni se duplica', function () {
        $nota = Comprobante::factory()->notaDeCreditoDe(facturaAutorizada())->create();

        $this->get(route('comprobantes.edit', $nota))->assertForbidden();
        $this->get(route('comprobantes.duplicar', $nota))->assertForbidden();
    });
});

describe('cómo se arma la nota', function () {
    it('copia el receptor de la factura, aunque el cliente haya cambiado', function () {
        $cliente = Cliente::factory()->for($this->emisor)->create(['nombre' => 'Antes']);
        $factura = facturaAutorizada(['cliente_id' => $cliente->id, 'receptor_nombre' => 'Antes']);
        $cliente->update(['nombre' => 'Después']);

        $nota = app(ArmadorDeComprobantes::class)->notaDeCreditoPara($factura->load('items'));

        expect($nota)
            ->receptor_nombre->toBe('Antes')
            ->cliente_id->toBe($cliente->id)
            ->tipo->toBe(TipoComprobante::NotaDeCreditoC)
            ->estado->toBe(EstadoComprobante::Borrador);
    });

    it('de servicios: el período de la factura y el vencimiento de hoy', function () {
        $reloj = new RelojFiscal;
        $factura = facturaAutorizada([
            'concepto' => Concepto::Servicios,
            'fecha_servicio_desde' => '2026-10-01',
            'fecha_servicio_hasta' => '2026-10-31',
            'fecha_vto_pago' => '2026-11-10',
        ]);

        $nota = app(ArmadorDeComprobantes::class)->notaDeCreditoPara($factura->load('items'));

        expect($nota->fecha_servicio_desde?->toDateString())->toBe('2026-10-01')
            ->and($nota->fecha_servicio_hasta?->toDateString())->toBe('2026-10-31')
            ->and($nota->fecha_vto_pago?->toDateString())->toBe($reloj->hoy()->toDateString());
    });
});

describe('lo que frena antes de llamar a ARCA', function () {
    it('un importe distinto al de la factura', function () {
        $nota = Comprobante::factory()->notaDeCreditoDe(facturaAutorizada())->conTotal(1_000)->create();

        expect(fn () => app(EmisorDeComprobantes::class)->emitir($nota))
            ->toThrow(ComprobanteNoEmitible::class, 'por el total de la factura');
    });

    it('una factura de otro ambiente', function () {
        $factura = facturaAutorizada();
        $nota = Comprobante::factory()->notaDeCreditoDe($factura)->create();
        // Sin pasar por el modelo: una autorizada no se modifica.
        Comprobante::query()->whereKey($factura->id)->update(['ambiente' => Ambiente::Produccion->value]);

        expect(fn () => app(EmisorDeComprobantes::class)->emitir($nota))
            ->toThrow(ComprobanteNoEmitible::class, 'del mismo ambiente');
    });

    it('una segunda nota para una factura ya anulada', function () {
        $factura = facturaAutorizada();
        Comprobante::factory()->notaDeCreditoDe($factura)->autorizado(1)->create();
        $otra = Comprobante::factory()->notaDeCreditoDe($factura)->create();

        expect(fn () => app(EmisorDeComprobantes::class)->emitir($otra))
            ->toThrow(EmisionBloqueada::class, 'ya tiene una nota de crédito');
        $this->arca->wsfe->assertNoLlamo('FECAESolicitar');
    });
});

describe('PDF y email', function () {
    it('el PDF dice NOTA DE CRÉDITO y nombra la factura que anula', function () {
        $factura = facturaAutorizada();
        $nota = Comprobante::factory()->notaDeCreditoDe($factura)->autorizado(1)->create();

        $html = view('pdf.comprobante-c', app(GeneradorDePdf::class)->datos($nota))->render();

        expect($html)->toContain('NOTA DE CRÉDITO')
            ->toContain('COD. 013')
            ->toContain('Comprobante asociado:</b> &nbsp;Factura C 00003-00000042 del '.$factura->fecha_emision->format('d/m/Y'))
            ->and(app(GeneradorDePdf::class)->nombreDeArchivo($nota))->toContain('_013_00003-00000001.pdf');
    });

    it('el email tiene su propio asunto y texto, sin la plantilla de facturas', function () {
        $this->emisor->update(['asunto_email' => 'Factura {numero}', 'plantilla_email' => 'Te mando la factura {numero}']);
        $nota = Comprobante::factory()->notaDeCreditoDe(facturaAutorizada())->autorizado(1)->create();
        $texto = new TextoDelEmail;

        expect($texto->asuntoPara($nota))->toBe('Nota de crédito C 00003-00000001 — Pablo Mandile')
            ->and($texto->para($nota))->toContain('que anula la factura C 00003-00000042');
    });
});

describe('registrar una nota hecha en la web de ARCA', function () {
    function datosNotaExterna(array $cambios = []): array
    {
        return [
            'punto_de_venta' => '2',
            'numero' => '15',
            'fecha' => (new RelojFiscal)->hoy()->toDateString(),
            'cae' => '86461234567890',
            ...$cambios,
        ];
    }

    it('la registra autorizada, sin llamar a ARCA, y la factura queda anulada', function () {
        $factura = facturaAutorizada();

        $this->post(route('comprobantes.nota-externa', $factura), datosNotaExterna())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('comprobantes.show', laNota()));

        $nota = laNota();
        expect($nota)
            ->estado->toBe(EstadoComprobante::Autorizado)
            ->emitido_fuera->toBeTrue()
            ->numero->toBe(15)
            ->cae->toBe('86461234567890')
            ->importe_total->toBe(150_000)
            ->comprobante_asociado_id->toBe($factura->id)
            ->and($nota->numeroCompleto())->toBe('00002-00000015');

        // El punto de venta de Comprobantes en línea queda cargado, pero apagado.
        expect(PuntoDeVenta::query()->where('numero', 2)->sole()->activo)->toBeFalse();
        $this->arca->wsfe->assertNoLlamo('FECAESolicitar');

        $this->get(route('comprobantes.show', $factura))
            ->assertInertia(fn (Assert $p) => $p
                ->where('comprobante.anulada', true)
                ->where('puede.anular', false));

        // Sin PDF ni email: esos los tiene ARCA.
        $this->get(route('comprobantes.show', $nota))
            ->assertInertia(fn (Assert $p) => $p
                ->where('comprobante.emitido_fuera', true)
                ->where('puede.enviar', false)
                ->where('email', null));
        $this->get(route('comprobantes.pdf', $nota))->assertNotFound();
    });

    it('descarta una nota de la app que había quedado rechazada', function () {
        respondeArcaParaLaNota(resultado: 'R');
        $factura = facturaAutorizada();
        $this->post(route('comprobantes.anular', $factura));

        $this->post(route('comprobantes.nota-externa', $factura), datosNotaExterna());

        expect(laNota())->emitido_fuera->toBeTrue()->estado->toBe(EstadoComprobante::Autorizado);
    });

    it('valida los datos y no deja registrar dos veces la misma', function () {
        $factura = facturaAutorizada();
        $otra = facturaAutorizada(numero: 43);

        $this->post(route('comprobantes.nota-externa', $factura), datosNotaExterna([
            'cae' => '123',
            'fecha' => $factura->fecha_emision->subDay()->toDateString(),
        ]))->assertSessionHasErrors(['cae', 'fecha']);

        $this->post(route('comprobantes.nota-externa', $factura), datosNotaExterna())->assertSessionHasNoErrors();
        $this->post(route('comprobantes.nota-externa', $otra), datosNotaExterna())->assertSessionHasErrors('numero');
    });

    it('no se registra para una factura ya anulada', function () {
        respondeArcaParaLaNota();
        $factura = facturaAutorizada();
        $this->post(route('comprobantes.anular', $factura));

        $this->post(route('comprobantes.nota-externa', $factura), datosNotaExterna())->assertForbidden();
    });
});
