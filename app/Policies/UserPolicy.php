<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'manajemen']);
    }

    public function view(User $user, User $model): bool
    {
        return $user->hasAnyRole(['admin', 'manajemen']);
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Admin cannot edit other admin accounts (prevents privilege escalation via account takeover).
     * Admin may always edit themselves.
     *
     * Superadmin is the one exception: it may manage other admins (data, SSO
     * link, Reset Password), because linking an admin to an SDM employee is a
     * takeover vector and someone has to be trusted with it. Superadmins still
     * cannot manage each other, so no superadmin can quietly take over another.
     * The same ability gates ResetPasswordAction and ForcePasswordChangeAction.
     */
    public function update(User $user, User $model): bool
    {
        if (! $user->hasRole('admin')) {
            return false;
        }

        if ($user->id === $model->id) {
            return true;
        }

        if (! $model->hasRole('admin')) {
            return true;
        }

        return $user->isSuperadmin() && ! $model->isSuperadmin();
    }

    public function delete(User $user, User $model): bool
    {
        if (! $user->hasRole('admin')) {
            return false;
        }

        if ($user->id === $model->id) {
            return false;
        }

        return ! $model->hasRole('admin');
    }

    public function restore(User $user, User $model): bool
    {
        return $user->hasRole('admin') && ! $model->hasRole('admin');
    }

    public function forceDelete(User $user, User $model): bool
    {
        return $user->hasRole('admin') && ! $model->hasRole('admin');
    }
}
