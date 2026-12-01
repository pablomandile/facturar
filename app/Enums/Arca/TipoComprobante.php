<?php

declare(strict_types=1);

namespace App\Enums\Arca;

/**
 * Los tipos de comprobante que emite la app, con el código de ARCA
 * (`CbteTipo`): factura C (la de monotributistas) y la nota de crédito C que
 * la anula. Cada tipo tiene su propia numeración en ARCA.
 */
enum TipoComprobante: int
{
    case FacturaC = 11;
    case NotaDeCreditoC = 13;

    public function etiqueta(): string
    {
        return match ($this) {
            self::FacturaC => 'Factura C',
            self::NotaDeCreditoC => 'Nota de crédito C',
        };
    }

    /** El título grande del PDF. */
    public function titulo(): string
    {
        return match ($this) {
            self::FacturaC => 'FACTURA',
            self::NotaDeCreditoC => 'NOTA DE CRÉDITO',
        };
    }

    /** Para el listado: una etiqueta de dos letras. */
    public function abreviatura(): string
    {
        return match ($this) {
            self::FacturaC => 'FC',
            self::NotaDeCreditoC => 'NC',
        };
    }

    /** La letra del recuadro y la clase que pide `FEParamGetCondicionIvaReceptor`. */
    public function clase(): string
    {
        return match ($this) {
            self::FacturaC, self::NotaDeCreditoC => 'C',
        };
    }

    public function esNotaDeCredito(): bool
    {
        return $this === self::NotaDeCreditoC;
    }
}
