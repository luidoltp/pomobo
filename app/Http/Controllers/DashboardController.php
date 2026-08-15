<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountOrderService;
use App\Services\BalanceService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        BalanceService $balances,
        AccountOrderService $accountOrder,
    ): View {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $accounts = $accountOrder->accessible($user)
            ->each(fn ($account) => $account->setAttribute('balance_minor', $balances->forAccount($account)));

        return view('dashboard', ['accounts' => $accounts]);
    }
}
