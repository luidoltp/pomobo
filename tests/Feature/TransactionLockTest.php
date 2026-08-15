<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\AuditLog;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionLockService;
use App\Services\TransactionRevisionService;
use App\Services\TransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionLockTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_writer_can_correct_before_lock_deadline(): void
    {
        [, $writer, $account, $transaction] = $this->scenario(7);
        CarbonImmutable::setTestNow('2026-08-08 09:59:59');

        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '9.00',
            'lock_version' => 0,
        ])->assertRedirect();

        $transaction->refresh();
        $this->assertSame(900, $transaction->effective_amount_minor);
        $this->assertNull($transaction->lock_state);
    }

    public function test_due_lock_blocks_writer_correction_and_deletion_without_cron(): void
    {
        [, $writer, $account, $transaction] = $this->scenario(7);
        CarbonImmutable::setTestNow('2026-08-08 10:00:00');

        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '9.00',
            'lock_version' => 0,
        ])->assertForbidden()->assertSee('This transaction is locked and cannot be corrected or deleted.');

        $transaction->refresh();
        $this->assertSame(Transaction::LOCK_AUTOMATIC, $transaction->lock_state);
        $this->assertSame(1, $transaction->lock_version);
        $this->assertSame(1000, $transaction->effective_amount_minor);

        $this->actingAs($writer)->delete(route('transactions.destroy', [$account, $transaction]), [
            'lock_version' => 1,
        ])->assertForbidden();

        $this->actingAs($writer)->get(route('transactions.show', [$account, $transaction]))
            ->assertOk()
            ->assertSee('Locked')
            ->assertDontSee('Save correction')
            ->assertDontSee('Delete with revision');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'transaction.locked_automatically',
            'subject_id' => (string) $transaction->id,
        ]);
    }

    public function test_admin_can_directly_edit_a_locked_transaction(): void
    {
        [$admin, , $account, $transaction] = $this->scenario(7);
        CarbonImmutable::setTestNow('2026-08-08 10:00:00');
        app(TransactionLockService::class)->persistDueLock($transaction);
        $transaction->refresh();

        $this->actingAs($admin)->patch(route('admin.transactions.direct-update', $transaction), [
            'amount' => '7.50',
            'note' => 'Administrative correction',
            'reason' => 'Receipt checked',
            'lock_version' => $transaction->lock_version,
        ])->assertRedirect();

        $transaction->refresh();
        $this->assertSame(750, $transaction->effective_amount_minor);
        $this->assertSame(Transaction::LOCK_AUTOMATIC, $transaction->lock_state);
    }

    public function test_admin_unlock_is_persistent_override_and_manual_relock_restores_lock(): void
    {
        [$admin, $writer, $account, $transaction] = $this->scenario(1);
        CarbonImmutable::setTestNow('2026-08-02 10:00:00');
        app(TransactionLockService::class)->lockAllDue();
        $transaction->refresh();

        $this->actingAs($admin)->post(route('admin.transactions.unlock', $transaction), [
            'reason' => 'Approved exception',
        ])->assertRedirect();

        $transaction->refresh();
        $this->assertSame(Transaction::LOCK_ADMIN_UNLOCKED, $transaction->lock_state);
        app(TransactionLockService::class)->lockAllDue();
        $transaction->refresh();
        $this->assertSame(Transaction::LOCK_ADMIN_UNLOCKED, $transaction->lock_state);

        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '8.00',
            'lock_version' => $transaction->lock_version,
        ])->assertRedirect();

        $transaction->refresh();
        $this->actingAs($admin)->post(route('admin.transactions.lock', $transaction), [
            'reason' => 'Exception ended',
        ])->assertRedirect();

        $transaction->refresh();
        $this->assertSame(Transaction::LOCK_ADMIN, $transaction->lock_state);
        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '7.00',
            'lock_version' => $transaction->lock_version,
        ])->assertForbidden();

        $this->assertDatabaseHas('audit_logs', ['event' => 'transaction.unlocked_by_admin', 'actor_user_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'transaction.locked_by_admin', 'actor_user_id' => $admin->id]);
    }

    public function test_correction_does_not_extend_deadline_and_policy_change_does_not_unlock(): void
    {
        [, $writer, $account, $transaction] = $this->scenario(7);
        $createdAt = $transaction->created_at;
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        app(TransactionRevisionService::class)->correct($transaction, $writer, 900, 'Before deadline', 0);
        $transaction->refresh();
        $this->assertTrue($createdAt->equalTo($transaction->created_at));

        CarbonImmutable::setTestNow('2026-08-08 10:00:00');
        app(TransactionLockService::class)->persistDueLock($transaction);
        $account->update(['transaction_lock_after_days' => null]);

        $transaction->refresh();
        $this->assertSame(Transaction::LOCK_AUTOMATIC, $transaction->lock_state);
    }

    public function test_existing_account_without_policy_keeps_previous_behavior(): void
    {
        [, $writer, $account, $transaction] = $this->scenario(null);
        CarbonImmutable::setTestNow('2036-08-01 10:00:00');

        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '6.00',
            'lock_version' => 0,
        ])->assertRedirect();

        $transaction->refresh();
        $this->assertSame(600, $transaction->effective_amount_minor);
        $this->assertNull($transaction->lock_state);
        $this->assertSame(0, AuditLog::query()->where('event', 'transaction.locked_automatically')->count());
    }

    public function test_admin_can_configure_or_disable_account_lock_period(): void
    {
        $admin = User::factory()->admin()->create(['locale' => 'en']);

        $this->actingAs($admin)->post(route('admin.accounts.store'), [
            'name' => 'Lock policy',
            'currency' => 'EUR',
            'transaction_lock_after_days' => '14',
        ])->assertRedirect();

        $account = Account::query()->where('name', 'Lock policy')->firstOrFail();
        $this->assertSame(14, $account->transaction_lock_after_days);

        $this->actingAs($admin)->put(route('admin.accounts.update', $account), [
            'name' => $account->name,
            'currency' => 'EUR',
            'transaction_lock_after_days' => '',
        ])->assertRedirect();
        $account->refresh();
        $this->assertNull($account->transaction_lock_after_days);

        $this->actingAs($admin)->put(route('admin.accounts.update', $account), [
            'name' => $account->name,
            'currency' => 'EUR',
            'transaction_lock_after_days' => '0',
        ])->assertSessionHasErrors('transaction_lock_after_days');
    }

    /** @return array{User, User, Account, Transaction} */
    private function scenario(?int $days): array
    {
        CarbonImmutable::setTestNow('2026-08-01 10:00:00');
        $admin = User::factory()->admin()->create(['locale' => 'en']);
        $writer = User::factory()->create(['locale' => 'en']);
        $account = Account::factory()->create(['transaction_lock_after_days' => $days]);
        AccountPermission::query()->create([
            'account_id' => $account->id,
            'user_id' => $writer->id,
            'access' => 'write',
        ]);
        $transaction = app(TransactionService::class)->book(
            $account,
            'deposit',
            1000,
            'Original',
            $writer,
            'web',
        );

        return [$admin, $writer, $account, $transaction];
    }
}
