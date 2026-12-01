<?php

declare(strict_types=1);

namespace App\Exceptions\Arca;

use App\Enums\Arca\Concepto;
use Carbon\CarbonInterface;

/**
 * No se puede mandar a ARCA: falta algo o algo no cierra, y se sabe antes de
 * llamar. El comprobante no cambia de estado.
 */
class ComprobanteNoEmitible extends ExcepcionDeArca
{
    public static function porEstado(string $estado): self
    {
        return new self("Un comprobante {$estado} no se puede emitir.");
    }

    public static function sinItems(): self
    {
        return new self('El comprobante no tiene ítems.');
    }

    public static function totalCero(): self
    {
        return new self('El total tiene que ser mayor que cero.');
    }

    public static function puntoDeVentaInactivo(): self
    {
        return new self('El punto de venta está desactivado o es de otro ambiente.');
    }

    public static function fueraDeVentana(CarbonInterface $fecha, Concepto $concepto): self
    {
        return new self(sprintf(
            'ARCA acepta la fecha del comprobante hasta %d días antes o después de hoy, y esta es del %s. Editala y volvé a emitir.',
            $concepto->ventanaDias(),
            $fecha->format('d/m/Y'),
        ));
    }

    public static function anteriorAlUltimo(CarbonInterface $fecha, CarbonInterface $ultima): self
    {
        return new self(sprintf(
            'La fecha (%s) es anterior a la del último comprobante de ese tipo en el punto de venta (%s): ARCA no lo permite.',
            $fecha->format('d/m/Y'),
            $ultima->format('d/m/Y'),
        ));
    }

    public static function consumidorFinalSobreElTope(int $tope): self
    {
        return new self('Desde $ '.number_format($tope / 100, 2, ',', '.').' hay que identificar al consumidor final con su DNI, CUIL o CUIT: elegí o cargá el cliente.');
    }

    /** Una nota de crédito sin factura, o con una que no se puede anular. */
    public static function asociadoInvalido(): self
    {
        return new self('La nota de crédito tiene que anular una factura C autorizada, del mismo emisor y del mismo ambiente.');
    }

    public static function importeDistintoDelAsociado(): self
    {
        return new self('La nota de crédito tiene que ser por el total de la factura que anula.');
    }

    public static function anteriorAlAsociado(CarbonInterface $fecha, CarbonInterface $factura): self
    {
        return new self(sprintf(
            'La nota de crédito (%s) no puede tener fecha anterior a la factura que anula (%s).',
            $fecha->format('d/m/Y'),
            $factura->format('d/m/Y'),
        ));
    }
}
