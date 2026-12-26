<?php

declare(strict_types=1);

namespace App\Core\Policies;

use App\Core\Models\Role;
use App\Core\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability('developer.roles');
    }

    public function create(User $user): bool
    {
        return $user->hasCapability('developer.roles');
    }

    public function update(User $user, Role $role): bool
    {
        return $user->hasCapability('developer.roles') && ! $role->isDeveloper();
    }

    public function delete(User $user, Role $role): bool
    {
        return $user->hasCapability('developer.roles') && ! $role->is_system;
    }

    /** Whether the role may be given to someone else. */
    public function assign(User $user, Role $role): bool
    {
        return $user->role->covers($role);
    }
}
