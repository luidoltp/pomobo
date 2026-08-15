<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\StaleTransactionRevisionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdminDirectUpdateTransactionRequest;
use App\Http\Requests\AdminTransactionActionRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Services\MoneyParser;
use App\Services\TransactionLockService;
use App\Services\TransactionService;
use Illuminate\Http\RedirectResponse;

class TransactionController extends Controller
{
    public function reverse(AdminTransactionActionRequest $request, Transaction $transaction, TransactionService $transactions): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $transactions->reverse($transaction, $user, $request->validated('reason'));

        return back()->with('status', __('ui.transactions.reversal_created'));
    }

    public function directUpdate(AdminDirectUpdateTransactionRequest $request, Transaction $transaction, TransactionService $transactions, MoneyParser $money): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $data = $request->validated();

        try {
            $transactions->directEdit($transaction, $user, $money->parseToMinor($data['amount']), $data['note'] ?? null, $data['reason'], (int) $data['lock_version']);
        } catch (StaleTransactionRevisionException $exception) {
            return back()->withErrors(['transaction' => $exception->getMessage()])->setStatusCode(409);
        }

        return back()->with('status', __('ui.transactions.direct_saved'));
    }

    public function lock(AdminTransactionActionRequest $request, Transaction $transaction, TransactionLockService $locks): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $locks->lockManually($transaction, $user, $request->validated('reason'));

        return back()->with('status', __('iteration.locks.locked_notice'));
    }

    public function unlock(AdminTransactionActionRequest $request, Transaction $transaction, TransactionLockService $locks): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $locks->unlockManually($transaction, $user, $request->validated('reason'));

        return back()->with('status', __('iteration.locks.unlocked_notice'));
    }

    public function destroy(AdminTransactionActionRequest $request, Transaction $transaction, TransactionService $transactions): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $transactions->deleteAsAdmin($transaction, $user, $request->validated('reason'));

        return redirect()->route('accounts.show', $transaction->account_id)->with('status', __('ui.transactions.direct_deleted'));
    }
}
