<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Transaction;

class BalanceService
{
    public function forAccount(Account $account): int
    {
        return $this->statisticsForAccount($account)['balance_cents'];
    }

    /** @return array{balance_cents: int, income_cents: int, expense_cents: int} */
    public function statisticsForAccount(Account $account): array
    {
        $totals = Transaction::query()
            ->where('account_id', $account->getKey())
            ->where('is_effectively_deleted', false)
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'deposit' THEN effective_amount_minor ELSE 0 END), 0) AS income_cents")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'withdrawal' THEN effective_amount_minor ELSE 0 END), 0) AS expense_cents")
            ->first();

        $income = (int) ($totals?->getAttribute('income_cents') ?? 0);
        $expense = (int) ($totals?->getAttribute('expense_cents') ?? 0);

        return [
            'balance_cents' => $income - $expense,
            'income_cents' => $income,
            'expense_cents' => $expense,
        ];
    }
}
