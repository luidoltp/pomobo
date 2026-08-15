<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\AuditLog;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\AuditService;
use App\Services\BalanceService;
use App\Services\TransactionLockService;
use App\Services\TransactionRevisionService;
use App\Services\TransactionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\Expectation;
use Mockery\MockInterface;
use Tests\TestCase;

class AdminDirectDeleteTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_delete_requires_an_administrator_and_a_reason(): void
    {
        $admin = User::factory()->admin()->create(['locale' => 'de']);
        $writer = User::factory()->create();
        $reader = User::factory()->create();
        $account = Account::factory()->create();
        $this->grant($account, $writer, 'write');
        $this->grant($account, $reader, 'read');
        $transaction = app(TransactionService::class)->book($account, 'deposit', 500, 'Nur Admin', $writer, 'web');

        $this->actingAs($admin)->get(route('transactions.show', [$account, $transaction]))
            ->assertOk()
            ->assertSee('Direkt löschen')
            ->assertSee('data-confirm=', false)
            ->assertSee('Grund für die Direktlöschung');

        $this->actingAs($writer)->get(route('transactions.show', [$account, $transaction]))
            ->assertOk()
            ->assertDontSee('Direkt löschen');
        $this->actingAs($reader)->delete(route('admin.transactions.destroy', $transaction), [
            'reason' => 'Nicht erlaubt',
        ])->assertForbidden();
        $this->actingAs($writer)->delete(route('admin.transactions.destroy', $transaction), [
            'reason' => 'Nicht erlaubt',
        ])->assertForbidden();

        $this->actingAs($admin)->delete(route('admin.transactions.destroy', $transaction))
            ->assertSessionHasErrors('reason');
        $this->actingAs($admin)->delete(route('admin.transactions.destroy', $transaction), [
            'reason' => 'zu',
        ])->assertSessionHasErrors('reason');
        $this->assertNotSoftDeleted('transactions', ['id' => $transaction->id]);

        $this->actingAs($admin)->delete(route('admin.transactions.destroy', $transaction), [
            'reason' => 'Doppelte Testbuchung',
        ])->assertRedirect(route('accounts.show', $account))
            ->assertSessionHas('status', 'Buchung wurde direkt gelöscht und auditiert.');

        $this->actingAs($admin)->delete(route('admin.transactions.destroy', $transaction), [
            'reason' => 'Noch einmal',
        ])->assertNotFound();
        $this->assertSame(1, AuditLog::query()
            ->where('event', 'transaction.direct_deleted')
            ->where('subject_id', (string) $transaction->id)
            ->count());
    }

    public function test_direct_delete_removes_corrected_income_and_expense_from_all_normal_reads(): void
    {
        $admin = User::factory()->admin()->create(['display_name' => 'Administrator']);
        $writer = User::factory()->create(['display_name' => 'Writer']);
        $account = Account::factory()->create(['name' => 'Direct delete account']);
        $this->grant($account, $writer, 'write');
        [, $plainToken] = app(ApiTokenService::class)->issue('direct-delete', $admin, [$account->id => 'read']);

        $transactions = app(TransactionService::class);
        $income = $transactions->book($account, 'deposit', 10000, 'Original income', $writer, 'web');
        $income = app(TransactionRevisionService::class)->correct(
            $income,
            $writer,
            8000,
            'Corrected income',
            0,
            'Receipt corrected',
        );
        $expense = $transactions->book($account, 'withdrawal', 2500, 'Ordinary expense', $writer, 'web');
        $revisionId = $income->revisions()->firstOrFail()->id;
        $previousAuditIds = AuditLog::query()->pluck('id')->all();

        $this->withToken($plainToken)->getJson('/api/v1/accounts/'.$account->id.'/transactions')
            ->assertOk()
            ->assertJsonFragment(['id' => $income->id, 'amount_minor' => 8000])
            ->assertJsonFragment(['id' => $expense->id, 'amount_minor' => 2500]);

        $this->actingAs($admin)->delete(route('admin.transactions.destroy', $income), [
            'reason' => 'Imported twice',
        ])->assertRedirect(route('accounts.show', $account));

        $this->assertSoftDeleted('transactions', ['id' => $income->id]);
        $this->assertDatabaseHas('transaction_revisions', ['id' => $revisionId]);
        $this->assertEqualsCanonicalizing($previousAuditIds, AuditLog::query()
            ->whereNot('event', 'transaction.direct_deleted')
            ->pluck('id')
            ->all());
        $this->actingAs($admin)->get(route('transactions.show', [$account, $income]))->assertNotFound();
        $this->actingAs($writer)->get(route('accounts.show', $account))
            ->assertOk()
            ->assertDontSee('Original income')
            ->assertDontSee('Corrected income');
        $this->actingAs($writer)->get(route('transactions.recent'))
            ->assertOk()
            ->assertDontSee('Original income')
            ->assertDontSee('Corrected income');

        $apiResponse = $this->withToken($plainToken)
            ->getJson('/api/v1/accounts/'.$account->id.'/transactions')
            ->assertOk();
        /** @var list<array{id: int}> $apiTransactions */
        $apiTransactions = $apiResponse->json('data');
        $apiIds = collect($apiTransactions)->pluck('id');
        $this->assertFalse($apiIds->contains($income->id));
        $this->assertTrue($apiIds->contains($expense->id));
        $this->assertStatistics($account, 0, 2500);

        $audit = AuditLog::query()
            ->where('event', 'transaction.direct_deleted')
            ->where('subject_id', (string) $income->id)
            ->firstOrFail();
        /** @var array<string, mixed> $metadata */
        $metadata = $audit->getAttribute('metadata');
        $this->assertSame($admin->id, $audit->actor_user_id);
        $this->assertNotNull($audit->created_at);
        $this->assertSame('direct_delete', $metadata['action']);
        $this->withToken($plainToken)->getJson('/api/v1/accounts/'.$account->id.'/balance')
            ->assertOk()
            ->assertJsonPath('data.income_cents', 0)
            ->assertJsonPath('data.expense_cents', 2500);
        $this->assertNotEmpty($metadata['direct_deleted_at']);
        $this->assertSame($income->id, $metadata['transaction_id']);
        $this->assertSame($account->id, $metadata['account_id']);
        $this->assertSame('Direct delete account', $metadata['account_name']);
        $this->assertSame('deposit', $metadata['type']);
        $this->assertSame(['amount_minor' => 10000, 'note' => 'Original income'], $metadata['original']);
        $this->assertSame(['amount_minor' => 8000, 'note' => 'Corrected income'], $metadata['effective']);
        $this->assertNull($metadata['lock_state']);
        $this->assertFalse($metadata['was_locked']);
        $this->assertSame(1, $metadata['revision_count']);
        $this->assertSame('Imported twice', $metadata['reason']);

        try {
            $transactions->deleteAsAdmin($income, $admin, 'Second service call');
            $this->fail('The second direct deletion did not reject the tombstoned row.');
        } catch (ModelNotFoundException) {
            $this->assertSame(1, AuditLog::query()
                ->where('event', 'transaction.direct_deleted')
                ->where('subject_id', (string) $income->id)
                ->count());
        }

        $this->actingAs($admin)->delete(route('admin.transactions.destroy', $expense), [
            'reason' => 'Expense was duplicated',
        ])->assertRedirect();
        $this->assertStatistics($account, 0, 0);
        $this->withToken($plainToken)->getJson('/api/v1/accounts/'.$account->id.'/transactions')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->withToken($plainToken)->getJson('/api/v1/accounts/'.$account->id.'/balance')
            ->assertOk()
            ->assertJsonPath('data.income_cents', 0)
            ->assertJsonPath('data.expense_cents', 0)
            ->assertJsonPath('data.balance_cents', 0);
    }

    public function test_direct_delete_preserves_a_normal_deletion_revision_and_its_audit(): void
    {
        $admin = User::factory()->admin()->create();
        $writer = User::factory()->create();
        $account = Account::factory()->create();
        $this->grant($account, $writer, 'write');
        $transaction = app(TransactionService::class)->book($account, 'withdrawal', 700, 'Writer deletion', $writer, 'web');
        $transaction = app(TransactionRevisionService::class)->delete(
            $transaction,
            $writer,
            0,
            'Entered accidentally',
        );
        $revisionId = $transaction->revisions()->firstOrFail()->id;
        $revisionAuditId = AuditLog::query()->where('event', 'transaction.revised')->firstOrFail()->id;
        $this->assertSame(0, app(BalanceService::class)->forAccount($account));

        $this->actingAs($admin)->delete(route('admin.transactions.destroy', $transaction), [
            'reason' => 'Remove test record',
        ])->assertRedirect();

        $this->assertDatabaseHas('transaction_revisions', ['id' => $revisionId, 'kind' => 'deletion']);
        $this->assertDatabaseHas('audit_logs', ['id' => $revisionAuditId, 'event' => 'transaction.revised']);
        $this->assertSame(0, app(BalanceService::class)->forAccount($account));
        $this->actingAs($writer)->get(route('accounts.show', $account))
            ->assertOk()
            ->assertDontSee('gelöschte Buchung');
        $this->actingAs($writer)->get(route('transactions.recent'))
            ->assertOk()
            ->assertDontSee('Writer deletion');
    }

    public function test_direct_delete_accepts_a_locked_recurring_transaction_without_changing_its_rule(): void
    {
        $admin = User::factory()->admin()->create();
        $account = Account::factory()->create();
        $rule = RecurringTransaction::query()->create([
            'account_id' => $account->id,
            'type' => 'deposit',
            'amount_minor' => 900,
            'note' => 'Weekly rule',
            'frequency' => 'weekly',
            'interval' => 1,
            'weekday' => 1,
            'starts_on' => '2026-08-17',
            'next_run_on' => '2026-08-17',
            'is_active' => true,
        ]);
        $transaction = app(TransactionService::class)->book(
            $account,
            'deposit',
            900,
            'Generated weekly transaction',
            null,
            'recurring',
        );
        app(TransactionLockService::class)->lockManually($transaction, $admin, 'Lock generated entry');
        $transaction->refresh();

        $this->actingAs($admin)->delete(route('admin.transactions.destroy', $transaction), [
            'reason' => 'Generated for wrong date',
        ])->assertRedirect();

        $this->assertSoftDeleted('transactions', ['id' => $transaction->id]);
        $this->assertDatabaseHas('recurring_transactions', ['id' => $rule->id, 'is_active' => true]);
        $audit = AuditLog::query()
            ->where('event', 'transaction.direct_deleted')
            ->where('subject_id', (string) $transaction->id)
            ->firstOrFail();
        /** @var array<string, mixed> $metadata */
        $metadata = $audit->getAttribute('metadata');
        $this->assertSame('recurring', $metadata['source']);
        $this->assertSame(Transaction::LOCK_ADMIN, $metadata['lock_state']);
        $this->assertTrue($metadata['was_locked']);
        $this->assertSame(0, $metadata['revision_count']);
    }

    public function test_direct_delete_rolls_back_the_tombstone_when_audit_fails(): void
    {
        $admin = User::factory()->admin()->create();
        $account = Account::factory()->create();
        $transaction = app(TransactionService::class)->book($account, 'deposit', 600, 'Rollback', $admin, 'web');
        $auditCount = AuditLog::query()->count();

        /** @var MockInterface&AuditService $auditMock */
        $auditMock = $this->mock(AuditService::class);
        /** @var Expectation $expectation */
        $expectation = $auditMock->shouldReceive('record');
        $expectation->andThrow(new \RuntimeException('Simulated audit failure'));

        try {
            app(TransactionService::class)->deleteAsAdmin($transaction, $admin, 'Rollback check');
            $this->fail('The simulated exception was not thrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated audit failure', $exception->getMessage());
        }

        $this->assertNotSoftDeleted('transactions', ['id' => $transaction->id]);
        $this->assertSame($auditCount, AuditLog::query()->count());
        $this->assertSame(600, app(BalanceService::class)->forAccount($account));
    }

    private function grant(Account $account, User $user, string $access): void
    {
        AccountPermission::query()->create([
            'account_id' => $account->id,
            'user_id' => $user->id,
            'access' => $access,
        ]);
    }

    private function assertStatistics(Account $account, int $income, int $expense): void
    {
        $statistics = app(BalanceService::class)->statisticsForAccount($account);
        $this->assertSame($income, $statistics['income_cents']);
        $this->assertSame($expense, $statistics['expense_cents']);
        $this->assertSame($income - $expense, $statistics['balance_cents']);
    }
}
