<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Arca\Ambiente;
use App\Enums\Arca\ResultadoLlamada;
use App\Enums\Arca\TipoComprobante;
use App\Enums\EstadoComprobante;
use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\Emisor;
use App\Models\EnvioDeComprobante;
use App\Models\LlamadaArca;
use App\Models\User;
use App\Services\Arca\RelojFiscal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Cuánto se usa la app, para el panel de administración: en general y por
 * cuenta.
 *
 * **Cantidades, nunca importes.** Lo que factura cada persona es información
 * suya: el administrador ve si la app se usa, no cuánto gana nadie. Los
 * meses son fiscales (RelojFiscal) y cuentan por `fecha_emision`, como el
 * panel de cada emisor.
 */
class EstadisticasDeUso
{
    public const DIAS_ACTIVA = 30;

    public const MESES_DEL_GRAFICO = 12;

    private readonly RelojFiscal $reloj;

    public function __construct()
    {
        $this->reloj = new RelojFiscal;
    }

    /** @return array<string, int> */
    public function resumen(): array
    {
        [$desde, $hasta] = $this->mesEnCurso();

        $facturasDelMes = $this->facturasAutorizadas()
            ->whereBetween('fecha_emision', [$desde, $hasta]);
        $enProduccion = $facturasDelMes->clone()->where('ambiente', Ambiente::Produccion->value);

        return [
            'cuentas' => User::query()->count(),
            'pendientes' => User::query()->whereNull('autorizado_en')->where('es_admin', false)->count(),
            'activas' => User::query()->where('ultima_actividad_en', '>=', now()->subDays(self::DIAS_ACTIVA))->count(),
            'en_produccion' => Emisor::query()->where('ambiente', Ambiente::Produccion->value)->count(),
            'facturas_del_mes' => $enProduccion->clone()->count(),
            'facturando_este_mes' => $enProduccion->clone()->distinct()->count('emisor_id'),
            'facturas_de_prueba_del_mes' => $facturasDelMes->clone()->where('ambiente', Ambiente::Homologacion->value)->count(),
        ];
    }

    /**
     * Lo que muestra cada fila del listado, en una sola consulta para toda la
     * página. Los dos ambientes juntos: es para ver si la cuenta factura.
     *
     * @param  Collection<int, User>  $usuarios  con `emisor` cargado
     * @return array<int, array{facturas: int, facturas_del_mes: int, ultima_factura_en: string|null}> por id de usuario
     */
    public function porCuenta(Collection $usuarios): array
    {
        [$desde, $hasta] = $this->mesEnCurso();
        $emisores = $usuarios->filter(fn (User $u): bool => $u->emisor !== null)
            ->mapWithKeys(fn (User $u): array => [$u->emisor->id => $u->id]);

        $filas = $emisores->isEmpty() ? collect() : $this->facturasAutorizadas()
            ->whereIn('emisor_id', $emisores->keys())
            ->groupBy('emisor_id')
            ->selectRaw('emisor_id, count(*) as facturas, sum(case when fecha_emision between ? and ? then 1 else 0 end) as del_mes, max(autorizado_en) as ultima', [$desde, $hasta])
            ->toBase()
            ->get()
            ->keyBy('emisor_id');

        return $usuarios->mapWithKeys(function (User $usuario) use ($filas): array {
            $fila = $usuario->emisor === null ? null : $filas->get($usuario->emisor->id);

            return [$usuario->id => [
                'facturas' => (int) ($fila->facturas ?? 0),
                'facturas_del_mes' => (int) ($fila->del_mes ?? 0),
                'ultima_factura_en' => $this->instante($fila->ultima ?? null),
            ]];
        })->all();
    }

    /** @return array<string, mixed> */
    public function deCuenta(User $usuario): array
    {
        $emisor = $usuario->emisor;

        return [
            'cuenta' => [
                'creada_en' => $usuario->created_at?->toIso8601String(),
                'autorizada_en' => $usuario->autorizado_en?->toIso8601String(),
                'ultima_actividad_en' => $usuario->ultima_actividad_en?->toIso8601String(),
                'email_verificado' => $usuario->hasVerifiedEmail(),
                'con_google' => $usuario->google_id !== null,
                'con_contrasena' => filled($usuario->getAuthPassword()),
                'dos_pasos' => $usuario->two_factor_confirmed_at !== null,
            ],
            'configuracion' => $emisor === null ? null : $this->configuracion($emisor),
            'uso' => $emisor === null ? null : $this->uso($emisor),
        ];
    }

    /** @return array<string, mixed> */
    private function configuracion(Emisor $emisor): array
    {
        $certificado = $emisor->certificadoVigente();

        return [
            'ambiente' => $emisor->ambiente->etiqueta(),
            'en_produccion' => $emisor->ambiente === Ambiente::Produccion,
            'certificado_vence' => $certificado?->valido_hasta?->toDateString(),
            'certificado_dias' => $certificado?->diasParaVencer(),
            'puntos_de_venta' => $emisor->puntosDeVenta()
                ->where('ambiente', $emisor->ambiente->value)
                ->where('activo', true)
                ->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function uso(Emisor $emisor): array
    {
        $comprobantes = Comprobante::query()->where('emisor_id', $emisor->id);
        $autorizadas = $this->facturasAutorizadas()->where('emisor_id', $emisor->id);
        $llamadas = LlamadaArca::query()
            ->where('emisor_id', $emisor->id)
            ->where('created_at', '>=', now()->subDays(self::DIAS_ACTIVA));
        $envios = EnvioDeComprobante::query()->whereIn('comprobante_id', $comprobantes->clone()->select('id'));

        return [
            'comprobantes' => $this->comprobantesPorAmbiente($emisor),
            'primera_factura_en' => $this->instante($autorizadas->clone()->min('autorizado_en')),
            'ultima_factura_en' => $this->instante($autorizadas->clone()->max('autorizado_en')),
            'clientes' => Cliente::query()->where('emisor_id', $emisor->id)->count(),
            'emails_enviados' => $envios->clone()->where('enviado', true)->count(),
            'emails_fallidos' => $envios->clone()->where('enviado', false)->count(),
            'llamadas_arca' => $llamadas->clone()->count(),
            'llamadas_arca_con_error' => $llamadas->clone()->where('resultado', '!=', ResultadoLlamada::Ok->value)->count(),
            'por_mes' => $this->facturasPorMes($emisor),
        ];
    }

    /**
     * Cuántos comprobantes hay en cada estado, por ambiente: homologación es
     * de prueba y no se mezcla con lo real.
     *
     * @return list<array{clave: string, etiqueta: string, produccion: int, homologacion: int}>
     */
    private function comprobantesPorAmbiente(Emisor $emisor): array
    {
        $conteo = Comprobante::query()
            ->where('emisor_id', $emisor->id)
            ->groupBy('ambiente', 'tipo', 'estado')
            ->selectRaw('ambiente, tipo, estado, count(*) as cantidad')
            ->toBase()
            ->get();

        $contar = fn (string $ambiente, callable $filtro): int => (int) $conteo
            ->filter(fn (stdClass $fila): bool => $fila->ambiente === $ambiente && $filtro($fila))
            ->sum('cantidad');

        $filas = [
            'facturas' => ['Facturas autorizadas', fn (stdClass $f): bool => (int) $f->tipo === TipoComprobante::FacturaC->value && $f->estado === EstadoComprobante::Autorizado->value],
            'notas_de_credito' => ['Notas de crédito autorizadas', fn (stdClass $f): bool => (int) $f->tipo === TipoComprobante::NotaDeCreditoC->value && $f->estado === EstadoComprobante::Autorizado->value],
            'con_problemas' => ['Rechazadas o con error', fn (stdClass $f): bool => in_array($f->estado, [EstadoComprobante::Rechazado->value, EstadoComprobante::Error->value], true)],
            'pendientes' => ['Pendientes en ARCA', fn (stdClass $f): bool => $f->estado === EstadoComprobante::Pendiente->value],
            'borradores' => ['Borradores', fn (stdClass $f): bool => $f->estado === EstadoComprobante::Borrador->value],
        ];

        return array_map(fn (string $clave, array $fila): array => [
            'clave' => $clave,
            'etiqueta' => $fila[0],
            'produccion' => $contar(Ambiente::Produccion->value, $fila[1]),
            'homologacion' => $contar(Ambiente::Homologacion->value, $fila[1]),
        ], array_keys($filas), $filas);
    }

    /**
     * Facturas autorizadas en cada uno de los últimos 12 meses fiscales, en el
     * ambiente en que trabaja hoy el emisor. Los meses sin facturas van en 0.
     *
     * @return array{ambiente: string, meses: list<array{mes: string, cantidad: int}>}
     */
    private function facturasPorMes(Emisor $emisor): array
    {
        $hoy = $this->reloj->hoy();
        $primero = $hoy->startOfMonth()->subMonthsNoOverflow(self::MESES_DEL_GRAFICO - 1);

        $porMes = $this->facturasAutorizadas()
            ->where('emisor_id', $emisor->id)
            ->where('ambiente', $emisor->ambiente->value)
            ->whereBetween('fecha_emision', [$primero->toDateString(), $hoy->endOfMonth()->toDateString()])
            ->pluck('fecha_emision')
            ->countBy(fn (mixed $fecha): string => CarbonImmutable::parse($fecha)->format('Y-m'));

        $meses = [];
        for ($mes = $primero; $mes->lte($hoy); $mes = $mes->addMonthNoOverflow()) {
            $meses[] = ['mes' => $mes->format('Y-m'), 'cantidad' => (int) $porMes->get($mes->format('Y-m'), 0)];
        }

        return ['ambiente' => $emisor->ambiente->etiqueta(), 'meses' => $meses];
    }

    /** @return Builder<Comprobante> */
    private function facturasAutorizadas(): Builder
    {
        return Comprobante::query()
            ->where('tipo', TipoComprobante::FacturaC->value)
            ->where('estado', EstadoComprobante::Autorizado->value);
    }

    /** @return array{string, string} */
    private function mesEnCurso(): array
    {
        $hoy = $this->reloj->hoy();

        return [$hoy->startOfMonth()->toDateString(), $hoy->endOfMonth()->toDateString()];
    }

    /** Un MAX() o MIN() de la base (UTC, sin zona) a ISO 8601. */
    private function instante(mixed $valor): ?string
    {
        return $valor === null ? null : Carbon::parse((string) $valor, 'UTC')->toIso8601String();
    }
}
