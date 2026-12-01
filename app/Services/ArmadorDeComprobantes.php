<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Arca\Ambiente;
use App\Enums\Arca\Concepto;
use App\Enums\Arca\CondicionIvaReceptor;
use App\Enums\Arca\TipoComprobante;
use App\Enums\Arca\TipoDocumento;
use App\Enums\EstadoComprobante;
use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\ComprobanteItem;
use App\Models\Emisor;
use App\Models\PuntoDeVenta;
use App\Services\Arca\RelojFiscal;
use App\Support\Dinero;
use Illuminate\Support\Facades\DB;

/**
 * Vuelca el formulario en un comprobante en borrador: ítems, totales y la
 * **copia** del receptor. Editar un rechazado o uno con error lo devuelve a
 * borrador y borra la respuesta de ARCA anterior.
 */
class ArmadorDeComprobantes
{
    public function __construct(private readonly RelojFiscal $reloj) {}

    /**
     * @param  array{punto_de_venta_id: int, cliente_id?: int|null, concepto: int, fecha_emision: string, fecha_servicio_desde?: string|null, fecha_servicio_hasta?: string|null, fecha_vto_pago?: string|null, observaciones?: string|null, enviar_al_autorizar?: bool, items: list<array{descripcion: string, cantidad: string, unidad?: string|null, precio_unitario: string}>}  $datos
     */
    public function guardar(Emisor $emisor, array $datos, ?Comprobante $comprobante = null): Comprobante
    {
        return DB::transaction(function () use ($emisor, $datos, $comprobante): Comprobante {
            $comprobante ??= new Comprobante;
            $concepto = Concepto::from((int) $datos['concepto']);
            $conServicios = $concepto->exigeFechasDeServicio();

            $comprobante->forceFill([
                'emisor_id' => $emisor->id,
                'punto_de_venta_id' => $datos['punto_de_venta_id'],
                'ambiente' => $emisor->ambiente,
                'tipo' => TipoComprobante::FacturaC,
                'concepto' => $concepto,
                'fecha_emision' => $datos['fecha_emision'],
                'fecha_servicio_desde' => $conServicios ? ($datos['fecha_servicio_desde'] ?? null) : null,
                'fecha_servicio_hasta' => $conServicios ? ($datos['fecha_servicio_hasta'] ?? null) : null,
                'fecha_vto_pago' => $conServicios ? ($datos['fecha_vto_pago'] ?? null) : null,
                'observaciones' => $datos['observaciones'] ?? null,
                // Una factura de prueba no se le manda al cliente (EnviarAlAutorizar).
                'enviar_al_autorizar' => ($datos['enviar_al_autorizar'] ?? false) && $emisor->ambiente === Ambiente::Produccion,
                'estado' => EstadoComprobante::Borrador,
                'numero' => null,
                'respuesta_arca' => null,
                'importe_neto' => 0,
                'importe_total' => 0,
            ]);
            $this->copiarReceptor($comprobante, isset($datos['cliente_id']) ? Cliente::query()->find($datos['cliente_id']) : null);
            $comprobante->save();

            $comprobante->items()->delete();
            foreach ($datos['items'] as $orden => $item) {
                $precio = Dinero::aCentavos($item['precio_unitario']);
                $comprobante->items()->create([
                    'orden' => $orden + 1,
                    'descripcion' => $item['descripcion'],
                    'cantidad' => $item['cantidad'],
                    'unidad' => $item['unidad'] ?? null,
                    'precio_unitario' => $precio,
                    'importe' => ComprobanteItem::importeDe($item['cantidad'], $precio),
                ]);
            }

            $comprobante->load('items');
            $comprobante->recalcular();
            $comprobante->save();

            return $comprobante;
        });
    }

    /**
     * La nota de crédito C que anula **entera** una factura autorizada, en
     * borrador. Copia todo de la factura, receptor incluido (no del cliente,
     * que pudo cambiar): tiene que ser su espejo. Solo cambian la fecha (hoy)
     * y el vencimiento del pago, que ARCA pide igual o posterior a la fecha.
     */
    public function notaDeCreditoPara(Comprobante $factura): Comprobante
    {
        return DB::transaction(function () use ($factura): Comprobante {
            $hoy = $this->reloj->hoy()->toDateString();
            $conServicios = $factura->concepto->exigeFechasDeServicio();

            $nota = new Comprobante;
            $nota->forceFill([
                'emisor_id' => $factura->emisor_id,
                'punto_de_venta_id' => $factura->punto_de_venta_id,
                'cliente_id' => $factura->cliente_id,
                'comprobante_asociado_id' => $factura->id,
                'ambiente' => $factura->ambiente,
                'tipo' => TipoComprobante::NotaDeCreditoC,
                'concepto' => $factura->concepto,
                'fecha_emision' => $hoy,
                'fecha_servicio_desde' => $factura->fecha_servicio_desde,
                'fecha_servicio_hasta' => $factura->fecha_servicio_hasta,
                'fecha_vto_pago' => $conServicios ? $hoy : null,
                'receptor_tipo_documento' => $factura->receptor_tipo_documento,
                'receptor_numero_documento' => $factura->receptor_numero_documento,
                'receptor_nombre' => $factura->receptor_nombre,
                'receptor_condicion_iva' => $factura->receptor_condicion_iva,
                'receptor_domicilio' => $factura->receptor_domicilio,
                'moneda' => $factura->moneda,
                'cotizacion' => $factura->cotizacion,
                'enviar_al_autorizar' => $factura->enviar_al_autorizar,
                'estado' => EstadoComprobante::Borrador,
                'importe_neto' => 0,
                'importe_total' => 0,
            ]);
            $nota->save();

            foreach ($factura->items as $item) {
                $nota->items()->create($item->only(['orden', 'descripcion', 'cantidad', 'unidad', 'precio_unitario', 'importe']));
            }

            $nota->load('items');
            $nota->recalcular();
            $nota->save();

            return $nota;
        });
    }

    /**
     * Registra una nota de crédito que se hizo **en la web de ARCA** y anula
     * esta factura. No se manda nada a ARCA: nace Autorizada con los datos que
     * figuran en el comprobante (es la única excepción a que solo
     * EmisorDeComprobantes autoriza). Es el espejo de la factura, igual que una
     * emitida desde acá, pero sin PDF ni email: esos los tiene ARCA.
     *
     * Comprobantes en línea usa sus propios puntos de venta: si el de la nota
     * no está cargado, se agrega desactivado, así no aparece para facturar.
     * Una nota de la app sin autorizar (borrador, rechazada) se descarta.
     *
     * @param  array{punto_de_venta: int, numero: int, fecha: string, cae: string}  $datos
     */
    public function registrarNotaDeCreditoExterna(Comprobante $factura, array $datos): Comprobante
    {
        return DB::transaction(function () use ($factura, $datos): Comprobante {
            $factura->loadMissing(['items', 'notasDeCredito']);

            foreach ($factura->notasDeCredito as $anterior) {
                if ($anterior->estado->esEditable()) {
                    $anterior->delete();
                }
            }

            $punto = PuntoDeVenta::query()
                ->where('emisor_id', $factura->emisor_id)
                ->where('ambiente', $factura->ambiente->value)
                ->where('numero', $datos['punto_de_venta'])
                ->first();

            if ($punto === null) {
                $punto = new PuntoDeVenta;
                $punto->forceFill([
                    'emisor_id' => $factura->emisor_id,
                    'ambiente' => $factura->ambiente,
                    'numero' => $datos['punto_de_venta'],
                    'descripcion' => 'Comprobantes en línea (web de ARCA)',
                    'activo' => false,
                ])->save();
            }

            $nota = $this->notaDeCreditoPara($factura);
            $nota->forceFill([
                'punto_de_venta_id' => $punto->id,
                'numero' => $datos['numero'],
                'fecha_emision' => $datos['fecha'],
                'fecha_vto_pago' => $nota->fecha_vto_pago === null ? null : $datos['fecha'],
                'estado' => EstadoComprobante::Autorizado,
                'emitido_fuera' => true,
                'enviar_al_autorizar' => false,
                'cae' => $datos['cae'],
                'autorizado_en' => now(),
            ])->save();

            return $nota;
        });
    }

    /**
     * Sin cliente: consumidor final sin identificar (DocTipo 99, DocNro 0).
     * Con cliente: sus datos de hoy, que quedan fijos en la factura.
     */
    private function copiarReceptor(Comprobante $comprobante, ?Cliente $cliente): void
    {
        $comprobante->forceFill($cliente === null ? [
            'cliente_id' => null,
            'receptor_tipo_documento' => TipoDocumento::ConsumidorFinal,
            'receptor_numero_documento' => '0',
            'receptor_nombre' => 'Consumidor Final',
            'receptor_condicion_iva' => CondicionIvaReceptor::ConsumidorFinal,
            'receptor_domicilio' => null,
        ] : [
            'cliente_id' => $cliente->id,
            'receptor_tipo_documento' => $cliente->tipo_documento,
            'receptor_numero_documento' => $cliente->numero_documento,
            'receptor_nombre' => $cliente->nombre,
            'receptor_condicion_iva' => $cliente->condicion_iva,
            'receptor_domicilio' => $cliente->domicilio,
        ]);
    }
}
