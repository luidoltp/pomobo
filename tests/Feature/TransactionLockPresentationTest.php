<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionLockService;
use App\Services\TransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionLockPresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_only_effectively_locked_transactions_show_localized_indicators(): void
    {
        $admin = User::factory()->admin()->create(['locale' => 'en']);
        $writer = User::factory()->create(['locale' => 'en']);
        $account = Account::factory()->create(['transaction_lock_after_days' => 7]);
        AccountPermission::query()->create([
            'account_id' => $account->id,
            'user_id' => $writer->id,
            'access' => 'write',
        ]);
        $transactions = app(TransactionService::class);
        $locks = app(TransactionLockService::class);

        CarbonImmutable::setTestNow('2026-07-20 10:00:00');
        $due = $transactions->book($account, 'deposit', 100, 'Due automatic lock', $writer, 'web');
        CarbonImmutable::setTestNow('2026-08-08 10:00:00');
        $open = $transactions->book($account, 'deposit', 200, 'Still open', $writer, 'web');
        CarbonImmutable::setTestNow('2026-08-10 10:00:00');
        $manual = $transactions->book($account, 'deposit', 300, 'Manual lock', $writer, 'web');
        $override = $transactions->book($account, 'deposit', 400, 'Admin unlocked', $writer, 'web');
        $locks->lockManually($manual, $admin, 'Presentation test');
        $locks->unlockManually($override, $admin, 'Presentation test');
        $this->assertTrue($locks->isEffectivelyLocked($due));
        $this->assertNull($due->fresh()?->lock_state);

        $journal = $this->actingAs($writer)->get(route('accounts.show', $account))->assertOk();
        $this->assertSame(2, substr_count((string) $journal->getContent(), 'data-testid="transaction-lock"'));
        $journal->assertSee('aria-label="Locked"', false)
            ->assertDontSee('aria-label="Unlocked"', false);

        $recent = $this->actingAs($writer)->get(route('transactions.recent'))->assertOk();
        $this->assertSame(2, substr_count((string) $recent->getContent(), 'data-testid="transaction-lock"'));

        $detail = $this->actingAs($writer)->get(route('transactions.show', [$account, $due]))->assertOk();
        $detail->assertSee('aria-label="Locked"', false)
            ->assertSee('data-native-back', false)
            ->assertSee('href="'.route('accounts.show', $account).'"', false);
        $this->assertSame(Transaction::LOCK_AUTOMATIC, $due->fresh()?->lock_state);

        $this->actingAs($writer)->get(route('transactions.show', [$account, $open]))
            ->assertOk()
            ->assertDontSee('data-testid="transaction-lock"', false);
        $this->actingAs($writer)->get(route('transactions.show', [$account, $override]))
            ->assertOk()
            ->assertDontSee('data-testid="transaction-lock"', false);

        $writer->update(['locale' => 'de']);
        $this->actingAs($writer)->get(route('accounts.show', $account))
            ->assertOk()
            ->assertSee('aria-label="Gesperrt"', false);
    }
}
