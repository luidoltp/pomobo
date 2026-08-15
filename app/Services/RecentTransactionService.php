<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class RecentTransactionService
{
    public function __construct(private readonly TransactionLockService $locks) {}

    /** @return LengthAwarePaginator<int, \stdClass> */
    public function forUser(User $user): LengthAwarePaginator
    {
        $accountIds = $user->is_admin
            ? Account::query()->pluck('id')
            : $user->accounts()->wherePivotIn('access', ['read', 'write'])->pluck('accounts.id');

        $created = DB::table('transactions')
            ->join('accounts', 'accounts.id', '=', 'transactions.account_id')
            ->leftJoin('users', 'users.id', '=', 'transactions.created_by_user_id')
            ->whereIn('transactions.account_id', $accountIds)
            ->whereNull('transactions.deleted_at')
            ->select([
                'transactions.id as transaction_id',
                'transactions.account_id',
                'accounts.name as account_name',
                'accounts.currency',
                'transactions.type',
                'transactions.amount_minor as event_amount_minor',
                'transactions.note as event_note',
                'transactions.created_at as event_at',
                'users.display_name as actor_name',
                'transactions.source',
                DB::raw("'created' AS event_type"),
            ]);

        $revisions = DB::table('transaction_revisions')
            ->join('transactions', 'transactions.id', '=', 'transaction_revisions.transaction_id')
            ->join('accounts', 'accounts.id', '=', 'transactions.account_id')
            ->whereIn('transactions.account_id', $accountIds)
            ->whereNull('transactions.deleted_at')
            ->select([
                'transactions.id as transaction_id',
                'transactions.account_id',
                'accounts.name as account_name',
                'accounts.currency',
                'transactions.type',
                DB::raw("CASE WHEN transaction_revisions.kind = 'deletion' THEN transaction_revisions.old_amount_minor ELSE transaction_revisions.new_amount_minor END AS event_amount_minor"),
                DB::raw("CASE WHEN transaction_revisions.kind = 'deletion' THEN transaction_revisions.old_note ELSE transaction_revisions.new_note END AS event_note"),
                'transaction_revisions.created_at as event_at',
                'transaction_revisions.actor_display_name as actor_name',
                DB::raw('NULL AS source'),
                'transaction_revisions.kind as event_type',
            ]);

        /** @var Builder $query */
        $query = DB::query()
            ->fromSub($created->unionAll($revisions), 'recent_activity')
            ->orderByDesc('event_at')
            ->orderByDesc('transaction_id');

        $paginator = $query->paginate((int) config('pomobo.transactions_per_page', 25));
        $transactionIds = $paginator->getCollection()
            ->map(fn (\stdClass $activity): int => (int) $activity->transaction_id)
            ->unique()
            ->values();
        $transactions = Transaction::query()
            ->with('account')
            ->whereKey($transactionIds)
            ->get()
            ->keyBy(fn (Transaction $transaction): int => (int) $transaction->getKey());

        return $paginator->through(function (\stdClass $activity) use ($transactions): \stdClass {
            $transaction = $transactions->get((int) $activity->transaction_id);
            $activity->is_locked = $transaction instanceof Transaction
                && $this->locks->isEffectivelyLocked($transaction);

            return $activity;
        });
    }
}
