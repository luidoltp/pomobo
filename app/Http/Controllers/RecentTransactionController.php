<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RecentTransactionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecentTransactionController extends Controller
{
    public function __invoke(Request $request, RecentTransactionService $recent): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return view('transactions.recent', [
            'activities' => $recent->forUser($user),
        ]);
    }
}
