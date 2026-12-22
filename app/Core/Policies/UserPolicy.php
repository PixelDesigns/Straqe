<?php

declare(strict_types=1);

namespace App\Core\Policies;

use App\Core\Models\User;
use App\Core\Models\UserStatus;

/**
 * Nobody can manage themselves here (that is what the account pages are for),
 * nor anyone whose role has more rights than their own.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability('users.view');
    }

    public function invite(User $user): bool
    {
        return $user->hasCapability('users.invite');
    }

    public function update(User $user, User $target): bool
    {
        return $user->hasCapability('users.edit') && $this->outranks($user, $target);
    }

    public function delete(User $user, User $target): bool
    {
        return $user->hasCapability('users.delete') && $this->outranks($user, $target);
    }

    public function resendInvitation(User $user, User $target): bool
    {
        return $user->hasCapability('users.invite')
            && $target->status === UserStatus::Invited
            && $this->outranks($user, $target);
    }

    private function outranks(User $user, User $target): bool
    {
        return ! $user->is($target) && $user->role->covers($target->role);
    }
}
