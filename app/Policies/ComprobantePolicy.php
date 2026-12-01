<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Arca\TipoComprobante;
use App\Enums\EstadoComprobante;
use App\Models\Comprobante;
use App\Models\User;

/**
 * Los comprobantes son del emisor de la cuenta. Uno autorizado no se edita
 * ni se borra (una factura se anula con una nota de crédito); uno pendiente
 * tampoco, hasta saber qué hizo ARCA con él.
 *
 * Una nota de crédito no se edita a mano: es el espejo de su factura. Sí se
 * puede borrar si quedó rechazada o con error, y eso libera a la factura.
 */
class ComprobantePolicy
{
    public function view(User $usuario, Comprobante $comprobante): bool
    {
        return $comprobante->emisor->usuario_id === $usuario->id;
    }

    public function update(User $usuario, Comprobante $comprobante): bool
    {
        return $this->view($usuario, $comprobante)
            && $comprobante->estado->esEditable()
            && ! $comprobante->tipo->esNotaDeCredito();
    }

    /** Duplicar arma una factura nueva: no tiene sentido desde una nota de crédito. */
    public function duplicar(User $usuario, Comprobante $comprobante): bool
    {
        return $this->view($usuario, $comprobante) && ! $comprobante->tipo->esNotaDeCredito();
    }

    /**
     * Anular con nota de crédito: una factura autorizada que todavía no tiene
     * una nota de crédito autorizada ni esperando a ARCA. Si tiene una en
     * borrador, rechazada o con error, anular la vuelve a emitir.
     */
    public function anular(User $usuario, Comprobante $comprobante): bool
    {
        if (! $this->view($usuario, $comprobante)
            || $comprobante->tipo !== TipoComprobante::FacturaC
            || $comprobante->estado !== EstadoComprobante::Autorizado) {
            return false;
        }

        $nota = $comprobante->notaDeCreditoViva();

        return $nota === null || $nota->estado->esEmitible();
    }

    public function emitir(User $usuario, Comprobante $comprobante): bool
    {
        return $this->view($usuario, $comprobante) && $comprobante->estado->esEmitible();
    }

    /**
     * Por email se manda solo lo que ARCA ya autorizó, y que emitió la app: de
     * una nota hecha en la web de ARCA no hay PDF.
     */
    public function enviar(User $usuario, Comprobante $comprobante): bool
    {
        return $this->view($usuario, $comprobante)
            && $comprobante->estado === EstadoComprobante::Autorizado
            && ! $comprobante->emitido_fuera;
    }

    public function delete(User $usuario, Comprobante $comprobante): bool
    {
        return $this->view($usuario, $comprobante) && $comprobante->estado->esEditable();
    }
}
