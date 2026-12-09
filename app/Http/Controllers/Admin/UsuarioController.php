<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AutorizadorDeCuentas;
use App\Services\EstadisticasDeUso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * El panel de administración de cuentas: quién se registró y si puede usar la
 * app. Solo para administradores (UserPolicy).
 */
class UsuarioController extends Controller
{
    private const POR_PAGINA = 25;

    private const FILTROS = ['pendientes', 'autorizadas', 'todas'];

    public function __construct(
        private readonly AutorizadorDeCuentas $autorizador,
        private readonly EstadisticasDeUso $estadisticas,
    ) {}

    public function index(Request $peticion): Response
    {
        $this->authorize('viewAny', User::class);

        $busqueda = trim($peticion->string('q')->toString());
        $resumen = $this->estadisticas->resumen();

        // Arranca en las pendientes si hay alguna, que es lo que hay que
        // resolver; si no, en todas: una lista vacía escondía el uso de cada cuenta.
        $filtro = in_array($peticion->query('filtro'), self::FILTROS, true)
            ? (string) $peticion->query('filtro')
            : ($resumen['pendientes'] > 0 ? 'pendientes' : 'todas');

        $usuarios = User::query()
            ->with('emisor')
            ->when($filtro === 'pendientes', fn (Builder $q) => $q->whereNull('autorizado_en')->where('es_admin', false))
            ->when($filtro === 'autorizadas', fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNotNull('autorizado_en')->orWhere('es_admin', true)))
            ->when($busqueda !== '', function (Builder $consulta) use ($busqueda) {
                $digitos = (string) preg_replace('/\D/', '', $busqueda);

                $consulta->where(fn (Builder $q) => $q
                    ->where('name', 'like', "%{$busqueda}%")
                    ->orWhere('email', 'like', "%{$busqueda}%")
                    ->orWhereHas('emisor', fn (Builder $q) => $q
                        ->where('razon_social', 'like', "%{$busqueda}%")
                        ->when($digitos !== '', fn (Builder $q) => $q->orWhere('cuit', 'like', "%{$digitos}%"))));
            })
            ->latest('id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        $uso = $this->estadisticas->porCuenta($usuarios->getCollection());

        $usuarios->through(fn (User $usuario): array => [
            'id' => $usuario->id,
            'nombre' => $usuario->name,
            'email' => $usuario->email,
            'creada_en' => $usuario->created_at?->toIso8601String(),
            'email_verificado' => $usuario->hasVerifiedEmail(),
            'con_google' => $usuario->google_id !== null,
            'es_admin' => $usuario->es_admin,
            'autorizada' => $usuario->estaAutorizado(),
            'autorizada_en' => $usuario->autorizado_en?->toIso8601String(),
            'emisor' => $usuario->emisor === null ? null : [
                'razon_social' => $usuario->emisor->razon_social,
                'cuit' => $usuario->emisor->cuit,
                'ambiente' => $usuario->emisor->ambiente->etiqueta(),
            ],
            'ultima_actividad_en' => $usuario->ultima_actividad_en?->toIso8601String(),
            'uso' => $uso[$usuario->id],
        ]);

        return Inertia::render('admin/Usuarios', [
            'usuarios' => $usuarios,
            'busqueda' => $busqueda,
            'filtro' => $filtro,
            'pendientes' => $resumen['pendientes'],
            'resumen' => $resumen,
            'diasActiva' => EstadisticasDeUso::DIAS_ACTIVA,
        ]);
    }

    /** El detalle de una cuenta: cómo la tiene configurada y cuánto usa la app. */
    public function show(User $usuario): Response
    {
        $this->authorize('view', $usuario);

        $usuario->load('emisor');

        return Inertia::render('admin/Usuario', [
            'usuario' => [
                'id' => $usuario->id,
                'nombre' => $usuario->name,
                'email' => $usuario->email,
                'es_admin' => $usuario->es_admin,
                'autorizada' => $usuario->estaAutorizado(),
                'emisor' => $usuario->emisor === null ? null : [
                    'razon_social' => $usuario->emisor->razon_social,
                    'cuit' => $usuario->emisor->cuitFormateado(),
                ],
            ],
            'estadisticas' => $this->estadisticas->deCuenta($usuario),
            'diasActiva' => EstadisticasDeUso::DIAS_ACTIVA,
        ]);
    }

    public function autorizar(User $usuario): RedirectResponse
    {
        $this->authorize('autorizar', $usuario);

        $avisado = $this->autorizador->autorizar($usuario);

        Inertia::flash('toast', $avisado
            ? ['type' => 'success', 'message' => "Se autorizó a {$usuario->name} y se le avisó por email."]
            : ['type' => 'warning', 'message' => "Se autorizó a {$usuario->name}, pero no se pudo mandar el email que le avisa."]);

        return back();
    }

    public function revocar(User $usuario): RedirectResponse
    {
        $this->authorize('revocar', $usuario);

        $this->autorizador->revocar($usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$usuario->name} ya no puede usar la app."]);

        return back();
    }
}
