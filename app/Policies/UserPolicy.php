<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * El panel de cuentas es solo de los administradores. Un administrador no se
 * autoriza ni se revoca: lo está siempre, y es lo que da `usuarios:admin`.
 */
class UserPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->es_admin;
    }

    public function view(User $usuario, User $cuenta): bool
    {
        return $usuario->es_admin;
    }

    public function autorizar(User $usuario, User $cuenta): bool
    {
        return $usuario->es_admin && ! $cuenta->es_admin;
    }

    public function revocar(User $usuario, User $cuenta): bool
    {
        return $this->autorizar($usuario, $cuenta);
    }
}
