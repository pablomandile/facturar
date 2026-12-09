<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anota cuándo usó la app cada cuenta (`users.ultima_actividad_en`), para las
 * estadísticas del panel de administración.
 *
 * Una escritura cada 15 minutos como mucho, y por el query builder: sin
 * eventos del modelo y sin tocar `updated_at`, que dice cuándo cambió la
 * cuenta, no cuándo se usó.
 */
class RegistrarActividad
{
    public const CADA_MINUTOS = 15;

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof User
            && ($usuario->ultima_actividad_en === null || $usuario->ultima_actividad_en->lt(now()->subMinutes(self::CADA_MINUTOS)))) {
            $ahora = now();
            DB::table('users')->where('id', $usuario->id)->update(['ultima_actividad_en' => $ahora]);
            $usuario->ultima_actividad_en = $ahora;
            $usuario->syncOriginalAttribute('ultima_actividad_en');
        }

        return $next($request);
    }
}
