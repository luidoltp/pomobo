<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TransactionLockService
{
    public function __construct(private readonly AuditService $audit) {}

    public function isEffectivelyLocked(Transaction $transaction, ?CarbonInterface $at = null): bool
    {
        if ($transaction->isLocked()) {
            return true;
        }

        if ($transaction->lock_state !== null) {
            return false;
        }

        $account = $transaction->relationLoaded('account')
            ? $transaction->account
            : $transaction->account()->first();

        if (! $account instanceof Account || $account->transaction_lock_after_days === null) {
            return false;
        }

        $effectiveAt = $at === null ? CarbonImmutable::now() : CarbonImmutable::instance($at);

        return $effectiveAt->gte(CarbonImmutable::instance($transaction->created_at)
            ->addDays($account->transaction_lock_after_days));
    }

    public function persistDueLock(Transaction $transaction, bool $rowIsLocked = false): Transaction
    {
        if (! $rowIsLocked) {
            return DB::transaction(function () use ($transaction): Transaction {
                $current = Transaction::query()
                    ->with('account')
                    ->whereKey($transaction->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                return $this->persistDueLock($current, true);
            }, attempts: 3);
        }

        if ($transaction->lock_state !== null) {
            return $transaction;
        }

        $account = $transaction->relationLoaded('account')
            ? $transaction->account
            : $transaction->account()->first();

        if (! $account instanceof Account || $account->transaction_lock_after_days === null) {
            return $transaction;
        }

        if (! $this->isEffectivelyLocked($transaction)) {
            return $transaction;
        }

        $lockedAt = CarbonImmutable::now();
        $transaction->forceFill([
            'lock_state' => Transaction::LOCK_AUTOMATIC,
            'locked_at' => $lockedAt,
            'locked_by_user_id' => null,
            'lock_version' => $transaction->lock_version + 1,
        ])->save();

        $this->audit->record('transaction.locked_automatically', null, $transaction, [
            'transaction_id' => $transaction->getKey(),
            'account_id' => $transaction->account_id,
            'cause' => Transaction::LOCK_AUTOMATIC,
            'created_at' => $transaction->created_at?->toAtomString(),
            'lock_after_days' => $account->transaction_lock_after_days,
            'locked_at' => $lockedAt->toAtomString(),
        ]);

        return $transaction;
    }

    public function assertUserMayRevise(Transaction $transaction): Transaction
    {
        $current = $this->persistDueLock($transaction);

        if ($current->isLocked()) {
            throw new HttpException(403, __('errors.transaction_locked'));
        }

        return $current;
    }

    public function lockManually(Transaction $transaction, User $actor, string $reason): Transaction
    {
        return DB::transaction(function () use ($transaction, $actor, $reason): Transaction {
            $current = Transaction::query()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            $lockedAt = CarbonImmutable::now();
            $previous = $current->lock_state;

            $current->forceFill([
                'lock_state' => Transaction::LOCK_ADMIN,
                'locked_at' => $lockedAt,
                'locked_by_user_id' => $actor->getKey(),
                'lock_version' => $current->lock_version + 1,
            ])->save();

            $this->audit->record('transaction.locked_by_admin', $actor, $current, [
                'transaction_id' => $current->getKey(),
                'account_id' => $current->account_id,
                'cause' => Transaction::LOCK_ADMIN,
                'previous_state' => $previous,
                'reason' => trim($reason),
                'locked_at' => $lockedAt->toAtomString(),
            ]);

            return $current->fresh(['account', 'lockedBy']) ?? $current;
        }, attempts: 3);
    }

    public function unlockManually(Transaction $transaction, User $actor, string $reason): Transaction
    {
        return DB::transaction(function () use ($transaction, $actor, $reason): Transaction {
            $current = Transaction::query()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            $previous = $current->lock_state;

            $current->forceFill([
                'lock_state' => Transaction::LOCK_ADMIN_UNLOCKED,
                'locked_at' => null,
                'locked_by_user_id' => $actor->getKey(),
                'lock_version' => $current->lock_version + 1,
            ])->save();

            $this->audit->record('transaction.unlocked_by_admin', $actor, $current, [
                'transaction_id' => $current->getKey(),
                'account_id' => $current->account_id,
                'cause' => Transaction::LOCK_ADMIN_UNLOCKED,
                'previous_state' => $previous,
                'reason' => trim($reason),
                'unlocked_at' => CarbonImmutable::now()->toAtomString(),
            ]);

            return $current->fresh(['account', 'lockedBy']) ?? $current;
        }, attempts: 3);
    }

    public function lockAllDue(): int
    {
        $locked = 0;

        Transaction::query()
            ->whereNull('lock_state')
            ->whereHas('account', fn ($query) => $query->whereNotNull('transaction_lock_after_days'))
            ->with('account')
            ->orderBy('id')
            ->chunkById(250, function ($transactions) use (&$locked): void {
                foreach ($transactions as $transaction) {
                    if ($this->persistDueLock($transaction)->lock_state === Transaction::LOCK_AUTOMATIC) {
                        $locked++;
                    }
                }
            });

        return $locked;
    }
}
