<?php

namespace App\Http\Controllers;

use App\Exceptions\StaleTransactionRevisionException;
use App\Http\Requests\DeleteTransactionRevisionRequest;
use App\Http\Requests\StoreTransactionRequest;
use App\Http\Requests\UpdateTransactionRevisionRequest;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\MoneyParser;
use App\Services\TransactionLockService;
use App\Services\TransactionRevisionService;
use App\Services\TransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function create(Account $account, BalanceService $balances): View
    {
        Gate::authorize('transact', $account);

        return view('transactions.create', [
            'account' => $account,
            'balanceMinor' => $balances->forAccount($account),
        ]);
    }

    public function show(Request $request, Account $account, Transaction $transaction, TransactionLockService $locks): View
    {
        Gate::authorize('view', $account);
        $this->ensureAccount($account, $transaction);
        $transaction = $locks->persistDueLock($transaction);
        $transaction->load(['creator', 'lockedBy', 'revisions.actor']);

        return view('transactions.show', compact('account', 'transaction'));
    }

    public function store(StoreTransactionRequest $request, Account $account, MoneyParser $money, TransactionService $transactions): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $data = $request->validated();
        $transaction = $transactions->book($account, $data['type'], $money->parseToMinor($data['amount']), $data['note'] ?? null, $user, 'web', isset($data['occurred_at']) ? CarbonImmutable::parse($data['occurred_at']) : null);

        return redirect()->route('accounts.show', $account)->with('status', __('ui.transactions.saved'))->with('transaction_id', $transaction->getKey());
    }

    public function update(UpdateTransactionRevisionRequest $request, Account $account, Transaction $transaction, MoneyParser $money, TransactionRevisionService $revisions): RedirectResponse
    {
        $this->ensureAccount($account, $transaction);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $data = $request->validated();

        try {
            $revisions->correct($transaction, $user, $money->parseToMinor($data['amount']), $data['note'] ?? null, (int) $data['lock_version'], $data['reason'] ?? null);
        } catch (StaleTransactionRevisionException $exception) {
            return back()->withErrors(['transaction' => $exception->getMessage()])->setStatusCode(409);
        }

        return back()->with('status', __('ui.transactions.correction_saved'));
    }

    public function destroy(DeleteTransactionRevisionRequest $request, Account $account, Transaction $transaction, TransactionRevisionService $revisions): RedirectResponse
    {
        $this->ensureAccount($account, $transaction);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $data = $request->validated();

        try {
            $revisions->delete($transaction, $user, (int) $data['lock_version'], $data['reason'] ?? null);
        } catch (StaleTransactionRevisionException $exception) {
            return back()->withErrors(['transaction' => $exception->getMessage()])->setStatusCode(409);
        }

        return back()->with('status', __('ui.transactions.revision_deleted'));
    }

    private function ensureAccount(Account $account, Transaction $transaction): void
    {
        abort_unless($transaction->account_id === $account->getKey(), 404);
    }
}
