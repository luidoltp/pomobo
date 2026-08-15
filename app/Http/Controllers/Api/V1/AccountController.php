<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ApiToken;
use App\Services\BalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function index(Request $request, BalanceService $balances): JsonResponse
    {
        $token = $this->token($request);
        $accounts = Account::query()->whereHas('apiTokenPermissions', fn ($query) => $query->where('api_token_id', $token->getKey()))
            ->orderBy('name')->get()->map(fn (Account $account) => $this->resource($account, $balances));

        return response()->json(['data' => $accounts]);
    }

    public function show(Request $request, Account $account, BalanceService $balances): JsonResponse
    {
        $this->notFoundUnlessAllowed($this->token($request), $account, 'read');

        return response()->json(['data' => $this->resource($account, $balances)]);
    }

    public function balance(Request $request, Account $account, BalanceService $balances): JsonResponse
    {
        $this->notFoundUnlessAllowed($this->token($request), $account, 'read');

        return response()->json(['data' => [
            'account_id' => $account->id,
            ...$this->statistics($account, $balances),
            'currency' => $account->currency,
        ]]);
    }

    /** @return array<string, mixed> */
    private function resource(Account $account, BalanceService $balances): array
    {
        return ['id' => $account->id, 'name' => $account->name, 'currency' => $account->currency, 'archived' => $account->is_archived, ...$this->statistics($account, $balances)];
    }

    /** @return array{balance_minor: int, balance_cents: int, income_cents: int, expense_cents: int} */
    private function statistics(Account $account, BalanceService $balances): array
    {
        $statistics = $balances->statisticsForAccount($account);

        return [
            'balance_minor' => $statistics['balance_cents'],
            ...$statistics,
        ];
    }

    private function token(Request $request): ApiToken
    {
        return $request->attributes->get('api_token');
    }

    private function notFoundUnlessAllowed(ApiToken $token, Account $account, string $access): void
    {
        abort_unless($token->canAccess($account, $access), 404);
    }
}
