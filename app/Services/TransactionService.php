<?php

namespace App\Services;

use App\Exceptions\StaleTransactionRevisionException;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TransactionService
{
    public function __construct(
        private readonly BalanceService $balances,
        private readonly AuditService $audit,
    ) {}

    public function book(
        Account $account,
        string $type,
        int $amountMinor,
        ?string $note,
        ?User $actor,
        string $source,
        ?CarbonInterface $occurredAt = null,
        ?string $externalReference = null,
        ?int $apiTokenId = null,
        ?Transaction $reverses = null,
    ): Transaction {
        if (! in_array($type, ['deposit', 'withdrawal'], true) || $amountMinor <= 0) {
            throw new InvalidArgumentException('Invalid transaction.');
        }

        return DB::transaction(function () use (
            $account, $type, $amountMinor, $note, $actor, $source,
            $occurredAt, $externalReference, $apiTokenId, $reverses,
        ): Transaction {
            Account::query()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $normalizedNote = filled($note) ? trim((string) $note) : null;

            $transaction = Transaction::query()->create([
                'account_id' => $account->getKey(),
                'type' => $type,
                'amount_minor' => $amountMinor,
                'effective_amount_minor' => $amountMinor,
                'note' => $normalizedNote,
                'effective_note' => $normalizedNote,
                'occurred_at' => $occurredAt ?? now(),
                'created_by_user_id' => $actor?->getKey(),
                'created_by_api_token_id' => $apiTokenId,
                'source' => $source,
                'external_reference' => $externalReference,
                'reverses_transaction_id' => $reverses?->getKey(),
            ]);

            $this->audit->record('transaction.created', $actor, $transaction, [
                'account_id' => $account->getKey(),
                'type' => $type,
                'amount_minor' => $amountMinor,
                'source' => $source,
            ]);

            return $transaction->setAttribute('balance_minor', $this->balances->forAccount($account));
        }, attempts: 3);
    }

    public function reverse(Transaction $transaction, User $actor, string $reason): Transaction
    {
        $account = $transaction->account;
        $type = $transaction->type === 'deposit' ? 'withdrawal' : 'deposit';

        if (! $account instanceof Account) {
            throw new InvalidArgumentException('Transaction has no account.');
        }

        return $this->book(
            $account,
            $type,
            $transaction->effectiveAmountMinor(),
            __('ui.transactions.reversal_note', ['reason' => $reason]),
            $actor,
            'admin',
            reverses: $transaction,
        );
    }

    public function directEdit(
        Transaction $transaction,
        User $actor,
        int $amountMinor,
        ?string $note,
        string $reason,
        int $expectedVersion,
    ): Transaction {
        if ($amountMinor <= 0) {
            throw new InvalidArgumentException(__('errors.amount_positive'));
        }

        return DB::transaction(function () use (
            $transaction, $actor, $amountMinor, $note, $reason, $expectedVersion,
        ): Transaction {
            $current = Transaction::query()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($current->lock_version !== $expectedVersion) {
                throw new StaleTransactionRevisionException(__('errors.stale_transaction'));
            }

            $old = ['amount_minor' => $current->effectiveAmountMinor(), 'note' => $current->effectiveNote()];
            $normalizedNote = filled($note) ? trim((string) $note) : null;

            $updated = Transaction::query()
                ->whereKey($current->getKey())
                ->where('lock_version', $expectedVersion)
                ->update([
                    'amount_minor' => $amountMinor,
                    'effective_amount_minor' => $amountMinor,
                    'note' => $normalizedNote,
                    'effective_note' => $normalizedNote,
                    'revision_count' => 0,
                    'is_effectively_deleted' => false,
                    'lock_version' => $expectedVersion + 1,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw new StaleTransactionRevisionException(__('errors.stale_transaction'));
            }

            $removedRevisionCount = $current->revisions()->delete();

            $this->audit->record('transaction.direct_updated', $actor, $current, [
                'reason' => trim($reason),
                'old' => $old,
                'transaction_id' => $current->getKey(),
                'removed_revision_count' => $removedRevisionCount,
                'new' => ['amount_minor' => $amountMinor, 'note' => $normalizedNote],
            ]);

            return $current->fresh(['creator', 'revisions']) ?? $current;
        }, attempts: 3);
    }

    public function deleteAsAdmin(Transaction $transaction, User $actor, string $reason): void
    {
        DB::transaction(function () use ($transaction, $actor, $reason): void {
            $current = Transaction::query()
                ->with('account')
                ->whereKey($transaction->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $deletedAt = now();

            $current->delete();
            $this->audit->record('transaction.direct_deleted', $actor, $current, [
                'action' => 'direct_delete',
                'direct_deleted_at' => $deletedAt->toIso8601String(),
                'transaction_id' => $current->getKey(),
                'account_id' => $current->account_id,
                'account_name' => $current->account?->name,
                'type' => $current->type,
                'original' => [
                    'amount_minor' => $current->amount_minor,
                    'note' => $current->note,
                ],
                'effective' => [
                    'amount_minor' => $current->effective_amount_minor,
                    'note' => $current->effective_note,
                ],
                'source' => $current->source,
                'lock_state' => $current->lock_state,
                'was_locked' => $current->isLocked(),
                'revision_count' => $current->revision_count,
                'reason' => trim($reason),
            ]);
        }, attempts: 3);
    }
}
