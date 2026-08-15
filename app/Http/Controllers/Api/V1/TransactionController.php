<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ApiIdempotency;
use App\Models\ApiToken;
use App\Models\Transaction;
use App\Services\BalanceService;
use App\Services\TransactionService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TransactionController extends Controller
{
    public function index(Request $request, Account $account): JsonResponse
    {
        $token = $this->token($request);
        abort_unless($token->canAccess($account, 'read'), 404);
        $transactions = $account->transactions()->orderByDesc('occurred_at')->paginate(25);

        return response()->json(['data' => $transactions->getCollection()->map(fn (Transaction $item) => $this->resource($item, $account, null)), 'meta' => ['current_page' => $transactions->currentPage(), 'last_page' => $transactions->lastPage()]]);
    }

    public function store(Request $request, Account $account, TransactionService $service, BalanceService $balances): JsonResponse
    {
        $token = $this->token($request);
        abort_unless($token->canAccess($account, 'write') && ! $account->is_archived, 404);
        $data = $request->validate([
            'type' => ['required', Rule::in(['deposit', 'withdrawal'])],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $key = $request->header('Idempotency-Key');
        $key = is_string($key) && $key !== '' ? mb_substr($key, 0, 191) : null;
        ksort($data);
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        $store = fn (): JsonResponse => DB::transaction(function () use ($token, $account, $service, $balances, $data, $key, $hash): JsonResponse {
            if ($key !== null) {
                $record = ApiIdempotency::query()->firstOrCreate(
                    ['api_token_id' => $token->getKey(), 'idempotency_key' => $key],
                    ['request_hash' => $hash],
                );

                if (! $record->wasRecentlyCreated) {
                    if (! hash_equals($record->request_hash, $hash)) {
                        return response()->json(['error' => ['code' => 'idempotency_conflict', 'message' => 'Key was used with another payload.']], 409);
                    }

                    if ($record->response_body === null) {
                        return response()->json(['error' => ['code' => 'idempotency_in_progress', 'message' => 'Request is still being processed.']], 409);
                    }

                    return response()->json($record->response_body, $record->response_status ?? 201);
                }
            }

            $transaction = $service->book($account, $data['type'], $data['amount_minor'], $data['note'] ?? null, null, 'api', apiTokenId: (int) $token->getKey());
            $body = ['data' => $this->resource($transaction, $account, $balances->forAccount($account))];

            if (isset($record)) {
                $record->update(['transaction_id' => $transaction->getKey(), 'response_body' => $body, 'response_status' => 201]);
            }

            return response()->json($body, 201);
        }, attempts: 3);

        try {
            return $store();
        } catch (UniqueConstraintViolationException $exception) {
            if ($key === null) {
                throw $exception;
            }

            return $store();
        }
    }

    /** @return array<string, mixed> */
    private function resource(Transaction $transaction, Account $account, ?int $balance): array
    {
        return [
            'id' => $transaction->id, 'account_id' => $account->id, 'type' => $transaction->type,
            'amount_minor' => $transaction->effectiveAmountMinor(), 'note' => $transaction->effectiveNote(),
            'balance_minor' => $balance, 'occurred_at' => $transaction->occurred_at->toISOString(),
        ];
    }

    private function token(Request $request): ApiToken
    {
        $token = $request->attributes->get('api_token');
        abort_unless($token instanceof ApiToken, 401);

        return $token;
    }
}
