<?php

namespace App\Services;

use App\Exceptions\StaleTransactionRevisionException;
use App\Models\Transaction;
use App\Models\TransactionRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TransactionRevisionService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly TransactionLockService $locks,
    ) {}

    public function correct(
        Transaction $transaction,
        User $actor,
        int $amountMinor,
        ?string $note,
        int $expectedVersion,
        ?string $reason = null,
    ): Transaction {
        if ($amountMinor <= 0) {
            throw new InvalidArgumentException(__('errors.amount_positive'));
        }

        return $this->revise($transaction, $actor, $amountMinor, $note, $expectedVersion, 'correction', $reason);
    }

    public function delete(Transaction $transaction, User $actor, int $expectedVersion, ?string $reason = null): Transaction
    {
        return $this->revise($transaction, $actor, 0, null, $expectedVersion, 'deletion', $reason);
    }

    private function revise(
        Transaction $transaction,
        User $actor,
        int $newAmountMinor,
        ?string $newNote,
        int $expectedVersion,
        string $kind,
        ?string $reason,
    ): Transaction {
        $result = DB::transaction(function () use (
            $transaction, $actor, $newAmountMinor, $newNote, $expectedVersion, $kind, $reason,
        ): array {
            $current = Transaction::query()
                ->with('account')
                ->whereKey($transaction->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->locks->persistDueLock($current, true);
            if ($current->isLocked()) {
                return ['locked' => true, 'transaction' => $current];
            }

            if ($current->is_effectively_deleted) {
                throw new InvalidArgumentException(__('errors.deleted_transaction_change'));
            }

            if ($current->lock_version !== $expectedVersion) {
                throw new StaleTransactionRevisionException(__('errors.stale_transaction'));
            }

            $oldAmountMinor = $current->effectiveAmountMinor();
            $oldNote = $current->effectiveNote();
            $normalizedNote = filled($newNote) ? trim((string) $newNote) : null;
            $nextVersion = $expectedVersion + 1;

            $updated = Transaction::query()
                ->whereKey($current->getKey())
                ->where('lock_version', $expectedVersion)
                ->whereNull('lock_state')
                ->orWhere(function ($query) use ($current, $expectedVersion): void {
                    $query->whereKey($current->getKey())
                        ->where('lock_version', $expectedVersion)
                        ->where('lock_state', Transaction::LOCK_ADMIN_UNLOCKED);
                })
                ->update([
                    'effective_amount_minor' => $newAmountMinor,
                    'effective_note' => $normalizedNote,
                    'is_effectively_deleted' => $kind === 'deletion',
                    'lock_version' => $nextVersion,
                    'revision_count' => DB::raw('revision_count + 1'),
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw new StaleTransactionRevisionException(__('errors.stale_transaction'));
            }

            TransactionRevision::query()->create([
                'transaction_id' => $current->getKey(),
                'version' => $nextVersion,
                'kind' => $kind,
                'old_amount_minor' => $oldAmountMinor,
                'new_amount_minor' => $newAmountMinor,
                'old_note' => $oldNote,
                'new_note' => $normalizedNote,
                'actor_user_id' => $actor->getKey(),
                'actor_display_name' => $actor->display_name,
                'reason' => filled($reason) ? trim((string) $reason) : null,
            ]);

            $this->audit->record('transaction.revised', $actor, $current, [
                'kind' => $kind,
                'version' => $nextVersion,
                'old' => ['amount_minor' => $oldAmountMinor, 'note' => $oldNote],
                'new' => ['amount_minor' => $newAmountMinor, 'note' => $normalizedNote],
            ]);

            return [
                'locked' => false,
                'transaction' => $current->fresh(['creator', 'revisions']) ?? $current,
            ];
        }, attempts: 3);

        if ($result['locked']) {
            throw new HttpException(403, __('errors.transaction_locked'));
        }

        return $result['transaction'];
    }
}
