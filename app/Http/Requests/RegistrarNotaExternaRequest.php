<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Arca\TipoComprobante;
use App\Models\Comprobante;
use App\Models\User;
use App\Services\Arca\RelojFiscal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Registrar una nota de crédito que se hizo en la web de ARCA (Comprobantes en
 * línea) y anula esta factura. No se consulta a ARCA: se cargan los datos que
 * figuran en el comprobante. Mismas condiciones que anular desde la app.
 */
class RegistrarNotaExternaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->user();

        return $usuario instanceof User && $usuario->can('anular', $this->factura());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $reloj = new RelojFiscal;

        return [
            'punto_de_venta' => ['required', 'integer', 'between:1,99999'],
            'numero' => ['required', 'integer', 'between:1,99999999'],
            'fecha' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$this->factura()->fecha_emision->toDateString(),
                'before_or_equal:'.$reloj->hoy()->toDateString(),
            ],
            'cae' => ['required', 'regex:/^\d{14}$/'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $factura = $this->factura();
                $repetida = Comprobante::query()
                    ->where('emisor_id', $factura->emisor_id)
                    ->where('ambiente', $factura->ambiente->value)
                    ->where('tipo', TipoComprobante::NotaDeCreditoC->value)
                    ->where('numero', (int) $this->input('numero'))
                    ->whereHas('puntoDeVenta', fn ($consulta) => $consulta->where('numero', (int) $this->input('punto_de_venta')))
                    ->exists();

                if ($repetida) {
                    $validator->errors()->add('numero', 'Esa nota de crédito ya está registrada.');
                }
            },
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'fecha.after_or_equal' => 'La nota de crédito no puede ser anterior a la factura.',
            'fecha.before_or_equal' => 'La fecha no puede ser posterior a hoy.',
            'cae.regex' => 'El CAE tiene 14 dígitos.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['punto_de_venta' => 'punto de venta', 'numero' => 'número'];
    }

    /** @return array{punto_de_venta: int, numero: int, fecha: string, cae: string} */
    public function datos(): array
    {
        return [
            'punto_de_venta' => (int) $this->validated('punto_de_venta'),
            'numero' => (int) $this->validated('numero'),
            'fecha' => (string) $this->validated('fecha'),
            'cae' => (string) $this->validated('cae'),
        ];
    }

    public function factura(): Comprobante
    {
        $comprobante = $this->route('comprobante');
        assert($comprobante instanceof Comprobante);

        return $comprobante;
    }
}
