<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Transaction;
use App\Services\BalanceService;
use App\Services\TransactionLockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function show(Request $request, Account $account, BalanceService $balances, TransactionLockService $locks): View
    {
        Gate::authorize('view', $account);

        $transactions = $account->transactions()
            ->with(['account', 'creator'])
            ->when($request->string('type')->isNotEmpty(), fn ($query) => $query->where('type', $request->string('type')))
            ->when($request->string('note')->isNotEmpty(), fn ($query) => $query->where('effective_note', 'like', '%'.$request->string('note').'%'))
            ->when($request->date('from'), fn ($query, $from) => $query->where('occurred_at', '>=', $from->startOfDay()))
            ->when($request->date('to'), fn ($query, $to) => $query->where('occurred_at', '<=', $to->endOfDay()))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate((int) config('pomobo.transactions_per_page', 25))
            ->withQueryString();

        $transactions->through(function (Transaction $transaction) use ($locks): Transaction {
            $transaction->setAttribute('is_effectively_locked', $locks->isEffectivelyLocked($transaction));

            return $transaction;
        });

        return view('accounts.show', ['account' => $account, 'transactions' => $transactions, 'balanceMinor' => $balances->forAccount($account)]);
    }
}
