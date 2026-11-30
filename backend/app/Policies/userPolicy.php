<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Ver listado de usuarios.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('listar_usuario');
    }

    /**
     * Ver un usuario.
     */
    public function view(User $user, User $model): bool
    {
        return $user->can('listar_usuario');
    }

    /**
     * Crear usuarios. Se usa tanto en el alta administrativa como en /auth/register.
     */
    public function create(User $user): bool
    {
        return $user->can('registrar_usuario');
    }

    /**
     * Actualizar usuarios.
     */
    public function update(User $user, User $model): bool
    {
        return $user->can('editar_usuario');
    }

    /**
     * Eliminar usuarios.
     */
    public function delete(User $user, User $model): bool
    {
        return $user->can('eliminar_usuario');
    }

    public function restore(User $user, User $model): bool
    {
        return $user->can('editar_usuario');
    }

    public function forceDelete(User $user, User $model): bool
    {
        return $user->can('eliminar_usuario');
    }
}
