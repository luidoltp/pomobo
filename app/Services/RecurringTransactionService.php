<?php

namespace App\Services;

use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\RecurringTransactionRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

class RecurringTransactionService
{
    public function __construct(
        private readonly TransactionService $transactions,
        private readonly NextRecurringOccurrenceCalculator $occurrences,
    ) {}

    public function runDue(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::now(config('pomobo.timezone'))->startOfDay();
        $processed = 0;

        foreach (RecurringTransaction::query()->where('is_active', true)->whereDate('next_run_on', '<=', $today)->orderBy('id')->get() as $rule) {
            while ($rule->is_active && $rule->next_run_on->lte($today) && ($rule->ends_on === null || $rule->next_run_on->lte($rule->ends_on))) {
                $scheduled = CarbonImmutable::parse($rule->next_run_on);
                $created = $this->runOne($rule, $scheduled);
                $processed += $created ? 1 : 0;
                $rule->refresh();

                if (! $created && $rule->next_run_on->isSameDay($scheduled)) {
                    break;
                }
            }
        }

        return $processed;
    }

    private function runOne(RecurringTransaction $rule, CarbonImmutable $scheduled): bool
    {
        try {
            return DB::transaction(function () use ($rule, $scheduled): bool {
                $locked = RecurringTransaction::query()->whereKey($rule->getKey())->lockForUpdate()->firstOrFail();
                $account = $locked->account;
                $existing = RecurringTransactionRun::query()
                    ->where('recurring_transaction_id', $locked->getKey())
                    ->whereDate('scheduled_for', $scheduled)
                    ->exists();

                if ($existing) {
                    $locked->update(['next_run_on' => $this->occurrences->next($locked, $scheduled)]);

                    return false;
                }

                $run = RecurringTransactionRun::query()->create([
                    'recurring_transaction_id' => $locked->getKey(),
                    'scheduled_for' => $scheduled,
                ]);
                if (! $account instanceof Account) {
                    throw new \RuntimeException('Recurring transaction has no account.');
                }

                $transaction = $this->transactions->book(
                    $account, $locked->type, $locked->amount_minor, $locked->note,
                    null, 'recurring', $scheduled->startOfDay(),
                    'recurring:'.$locked->getKey().':'.$scheduled->toDateString(),
                );
                $run->update(['transaction_id' => $transaction->getKey()]);
                $locked->update(['next_run_on' => $this->occurrences->next($locked, $scheduled)]);

                return true;
            }, attempts: 3);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public function nextDate(RecurringTransaction $rule, CarbonImmutable $from): CarbonImmutable
    {
        return $this->occurrences->next($rule, $from);
    }
}
