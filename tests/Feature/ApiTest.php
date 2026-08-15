<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\TransactionRevisionService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_expired_and_revoked_tokens_are_rejected(): void
    {
        $this->getJson('/api/v1/accounts')->assertUnauthorized();
        $admin = User::factory()->admin()->create();
        [$expired, $plainExpired] = app(ApiTokenService::class)->issue('expired', $admin, [], now()->subDay());
        $this->withToken($plainExpired)->getJson('/api/v1/accounts')->assertUnauthorized();
        [$revoked, $plainRevoked] = app(ApiTokenService::class)->issue('revoked', $admin, []);
        $revoked->update(['revoked_at' => now()]);
        $this->withToken($plainRevoked)->getJson('/api/v1/accounts')->assertUnauthorized();
        $this->assertNotNull($expired->token_hash);
    }

    public function test_account_permissions_prevent_enumeration(): void
    {
        $admin = User::factory()->admin()->create();
        $visible = Account::factory()->create(['name' => 'Visible']);
        $hidden = Account::factory()->create(['name' => 'Hidden']);
        [, $plain] = app(ApiTokenService::class)->issue('reader', $admin, [$visible->id => 'read']);

        $this->withToken($plain)->getJson('/api/v1/accounts')->assertOk()->assertJsonFragment(['name' => 'Visible'])->assertJsonMissing(['name' => 'Hidden']);
        $this->withToken($plain)->getJson('/api/v1/accounts/'.$hidden->id)->assertNotFound();
        $this->withToken($plain)->postJson('/api/v1/accounts/'.$visible->id.'/transactions', ['type' => 'deposit', 'amount_minor' => 100])->assertNotFound();
    }

    public function test_write_token_books_integer_amount_idempotently(): void
    {
        $admin = User::factory()->admin()->create();
        $account = Account::factory()->create();
        [, $plain] = app(ApiTokenService::class)->issue('writer', $admin, [$account->id => 'write']);
        $payload = ['type' => 'deposit', 'amount_minor' => 1234, 'note' => 'API'];
        $headers = ['Idempotency-Key' => 'same-key'];

        $first = $this->withToken($plain)->postJson('/api/v1/accounts/'.$account->id.'/transactions', $payload, $headers);
        $first->assertCreated()->assertJsonPath('data.amount_minor', 1234)->assertJsonPath('data.balance_minor', 1234);
        $this->withToken($plain)->postJson('/api/v1/accounts/'.$account->id.'/transactions', $payload, $headers)
            ->assertCreated()->assertExactJson($first->json());
        $this->assertDatabaseCount('transactions', 1);

        $this->withToken($plain)->postJson('/api/v1/accounts/'.$account->id.'/transactions', [
            'type' => 'deposit', 'amount_minor' => 999,
        ], $headers)->assertConflict()->assertJsonPath('error.code', 'idempotency_conflict');
    }

    public function test_account_statistics_follow_effective_journal_state_and_invariant(): void
    {
        $admin = User::factory()->admin()->create();
        $account = Account::factory()->create();
        [, $plain] = app(ApiTokenService::class)->issue('statistics', $admin, [$account->id => 'read']);
        $transactions = app(TransactionService::class);
        $revisions = app(TransactionRevisionService::class);

        $expenseOnly = Account::factory()->create();
        [, $expenseOnlyToken] = app(ApiTokenService::class)->issue(
            'expense-only',
            $admin,
            [$expenseOnly->id => 'read'],
        );
        $transactions->book($expenseOnly, 'withdrawal', 275, 'Only expense', $admin, 'web');
        $this->assertStatistics($expenseOnlyToken, $expenseOnly, 0, 275);

        $income = $transactions->book($account, 'deposit', 10000, 'Income', $admin, 'web');
        $this->assertStatistics($plain, $account, 10000, 0);

        $expense = $transactions->book($account, 'withdrawal', 3500, 'Expense', $admin, 'web');
        $this->assertStatistics($plain, $account, 10000, 3500);

        $revisions->correct($income, $admin, 8000, 'Corrected income', 0);
        $this->assertStatistics($plain, $account, 8000, 3500);

        $revisions->delete($expense, $admin, 0);
        $this->assertStatistics($plain, $account, 8000, 0);

        $largeExpense = $transactions->book($account, 'withdrawal', 9000, 'Negative balance', $admin, 'web');
        $this->assertStatistics($plain, $account, 8000, 9000);

        $automatic = $transactions->book($account, 'deposit', 500, 'Automatic', null, 'recurring');
        $this->assertStatistics($plain, $account, 8500, 9000);

        $transactions->directEdit($automatic, $admin, 600, 'Admin direct', 'Receipt', 0);
        $this->assertStatistics($plain, $account, 8600, 9000);
        $this->assertSame(9000, $largeExpense->effective_amount_minor);
    }

    private function assertStatistics(string $plain, Account $account, int $income, int $expense): void
    {
        $response = $this->withToken($plain)->getJson('/api/v1/accounts/'.$account->id.'/balance')->assertOk();
        $response->assertJsonPath('data.income_cents', $income)
            ->assertJsonPath('data.expense_cents', $expense)
            ->assertJsonPath('data.balance_cents', $income - $expense)
            ->assertJsonPath('data.balance_minor', $income - $expense);
        $this->assertSame(
            $response->json('data.income_cents') - $response->json('data.expense_cents'),
            $response->json('data.balance_cents'),
        );

        $this->withToken($plain)->getJson('/api/v1/accounts/'.$account->id)
            ->assertOk()
            ->assertJsonPath('data.income_cents', $income)
            ->assertJsonPath('data.expense_cents', $expense)
            ->assertJsonPath('data.balance_cents', $income - $expense);
    }

    public function test_api_requests_are_rate_limited_per_token(): void
    {
        $admin = User::factory()->admin()->create();
        [, $plain] = app(ApiTokenService::class)->issue('rate limited', $admin, []);

        for ($request = 0; $request < 60; $request++) {
            $this->withToken($plain)
                ->getJson('/api/v1/accounts')
                ->assertOk();
        }

        $this->withToken($plain)
            ->getJson('/api/v1/accounts')
            ->assertTooManyRequests();
    }

    public function test_plain_token_is_not_stored(): void
    {
        $admin = User::factory()->admin()->create();
        [, $plain] = app(ApiTokenService::class)->issue('test', $admin, []);
        $stored = ApiToken::query()->firstOrFail();

        $this->assertStringNotContainsString($plain, $stored->token_hash);
    }
}
