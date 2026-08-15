<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\User;

class AccountPolicy
{
    public function before(User $user): ?bool
    {
        return $user->is_admin ? true : null;
    }

    public function view(User $user, Account $account): bool
    {
        return $account->permissions()
            ->where('user_id', $user->getKey())
            ->whereIn('access', ['read', 'write'])
            ->exists();
    }

    public function transact(User $user, Account $account): bool
    {
        return ! $account->is_archived && $account->permissions()
            ->where('user_id', $user->getKey())
            ->where('access', 'write')
            ->exists();
    }
}
