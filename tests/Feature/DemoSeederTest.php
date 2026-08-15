<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\TransactionRevision;
use App\Models\User;
use App\Services\BalanceService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_demo_contains_neutral_users_rich_activity_and_lock_scenarios(): void
    {
        CarbonImmutable::setTestNow('2026-08-14 16:00:00');
        app(DemoSeeder::class)->run();

        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $writer = User::query()->where('username', 'john')->firstOrFail();
        $reader = User::query()->where('username', 'jane')->firstOrFail();
        $this->assertTrue($admin->is_admin);
        $this->assertTrue(Hash::check('Pomobo-Demo-Write-2026', $writer->password));
        $this->assertTrue(Hash::check('Pomobo-Demo-Read-2026', $reader->password));

        $john = Account::query()->where('name', 'John')->firstOrFail();
        $jane = Account::query()->where('name', 'Jane')->firstOrFail();
        $activity = Account::query()->where('name', 'Shared activities')->firstOrFail();
        $this->assertSame('write', $activity->permissions()->where('user_id', $writer->id)->value('access'));
        $this->assertFalse($activity->permissions()->where('user_id', $reader->id)->exists());
        $this->assertSame(7, $john->transaction_lock_after_days);
        $this->assertSame(14, $jane->transaction_lock_after_days);
        $this->assertNull($activity->transaction_lock_after_days);
        $this->assertSame(5, $john->transactions()->count());
        $this->assertSame(4, $jane->transactions()->count());
        $this->assertSame(34, $activity->transactions()->count());
        $this->assertSame(43, Transaction::query()->count());
        $this->assertSame(3, TransactionRevision::query()->where('kind', 'correction')->count());
        $this->assertSame(1, TransactionRevision::query()->where('kind', 'deletion')->count());
        $this->assertSame(4, Transaction::query()->where('lock_state', Transaction::LOCK_AUTOMATIC)->count());
        $this->assertSame(1, Transaction::query()->where('lock_state', Transaction::LOCK_ADMIN)->count());
        $this->assertSame(1, Transaction::query()->where('lock_state', Transaction::LOCK_ADMIN_UNLOCKED)->count());
        $this->assertTrue(Transaction::query()->where('source', 'recurring')->exists());
        $this->assertTrue(RecurringTransaction::query()->where('is_active', true)->exists());

        $this->assertTrue(Transaction::query()->where('external_reference', 'demo-direct-delete-test')->exists());
        $dates = Transaction::query()->get(['created_at'])
            ->map(fn (Transaction $transaction): string => $transaction->created_at->toDateString())
            ->unique();
        foreach (range(0, 29) as $day) {
            $this->assertTrue($dates->contains(CarbonImmutable::now()->subDays($day)->toDateString()));
        }

        $correctedThenLocked = Transaction::query()->where('external_reference', 'demo-corrected-then-locked')->firstOrFail();
        $this->assertSame(1, $correctedThenLocked->revision_count);
        $this->assertSame(Transaction::LOCK_AUTOMATIC, $correctedThenLocked->lock_state);

        $statistics = app(BalanceService::class)->statisticsForAccount($activity);
        $this->assertLessThan(0, $statistics['balance_cents']);
        $this->assertSame(
            $statistics['balance_cents'],
            $statistics['income_cents'] - $statistics['expense_cents'],
        );
    }
}
