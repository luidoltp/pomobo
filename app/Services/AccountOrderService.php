<?php

namespace App\Services;

use App\Models\Account;
use App\Models\User;
use App\Models\UserAccountPreference;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AccountOrderService
{
    /** @return EloquentCollection<int, Account> */
    public function accessible(User $user): EloquentCollection
    {
        $accounts = Account::query()
            ->when(! $user->is_admin, fn ($query) => $query->whereHas(
                'permissions',
                fn ($permissions) => $permissions->where('user_id', $user->getKey())
                    ->whereIn('access', ['read', 'write']),
            ))
            ->with(['permissions' => fn ($query) => $query->where('user_id', $user->getKey())])
            ->orderBy('is_archived')
            ->orderBy('name')
            ->get();

        return $this->sort($user, $accounts);
    }

    /**
     * @param  EloquentCollection<int, Account>  $accounts
     * @return EloquentCollection<int, Account>
     */
    public function sort(User $user, EloquentCollection $accounts): EloquentCollection
    {
        $positions = UserAccountPreference::query()
            ->where('user_id', $user->getKey())
            ->whereIn('account_id', $accounts->modelKeys())
            ->pluck('position', 'account_id');

        $next = ($positions->max() ?? -1) + 1;
        $missing = $accounts->reject(fn (Account $account) => $positions->has($account->getKey()));
        foreach ($missing as $account) {
            $positions->put($account->getKey(), $next++);
        }

        $sorted = $accounts->sortBy(
            fn (Account $account) => sprintf('%010d-%010d', $positions->get($account->getKey()), $account->getKey()),
        )->values();

        $this->persist($user, array_values(array_map('intval', $sorted->modelKeys())));

        return new EloquentCollection($sorted->all());
    }

    /** @param list<int> $accountIds */
    public function update(User $user, array $accountIds): void
    {
        $accessibleIds = $this->accessibleIds($user);
        $requested = collect($accountIds)->unique()->filter(fn (int $id) => $accessibleIds->contains($id));
        $complete = $requested->concat($accessibleIds->diff($requested))->values();
        $this->persist($user, array_values(array_map('intval', $complete->all())));
    }

    /** @return Collection<int, int> */
    private function accessibleIds(User $user): Collection
    {
        return Account::query()
            ->when(! $user->is_admin, fn ($query) => $query->whereHas(
                'permissions',
                fn ($permissions) => $permissions->where('user_id', $user->getKey())
                    ->whereIn('access', ['read', 'write']),
            ))
            ->orderBy('is_archived')->orderBy('name')->pluck('id');
    }

    /** @param list<int> $accountIds */
    private function persist(User $user, array $accountIds): void
    {
        DB::transaction(function () use ($user, $accountIds): void {
            UserAccountPreference::query()
                ->where('user_id', $user->getKey())
                ->whereNotIn('account_id', $accountIds ?: [-1])
                ->delete();

            foreach ($accountIds as $position => $accountId) {
                UserAccountPreference::query()->updateOrCreate(
                    ['user_id' => $user->getKey(), 'account_id' => $accountId],
                    ['position' => $position],
                );
            }
        });
    }
}
