<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Services\BalanceService;
use App\Services\RecurringTransactionService;
use App\Support\E2eTestClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecurringTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_missed_daily_runs_are_caught_up_once(): void
    {
        $account = Account::factory()->create();
        RecurringTransaction::query()->create([
            'account_id' => $account->id, 'type' => 'deposit', 'amount_minor' => 100,
            'frequency' => 'daily', 'interval' => 1, 'starts_on' => '2026-01-01',
            'next_run_on' => '2026-01-01', 'is_active' => true,
        ]);

        $service = app(RecurringTransactionService::class);
        $this->assertSame(3, $service->runDue(CarbonImmutable::parse('2026-01-03')));
        $this->assertSame(0, $service->runDue(CarbonImmutable::parse('2026-01-03')));
        $this->assertDatabaseCount('recurring_transaction_runs', 3);
        $this->assertDatabaseCount('transactions', 3);
        $this->assertSame(300, app(BalanceService::class)->forAccount($account));
    }

    public function test_missed_weekly_runs_are_caught_up_once_using_the_frozen_backend_clock(): void
    {
        config([
            'pomobo.timezone' => 'Europe/Vienna',
            'pomobo.e2e_test_now' => '2026-02-02T12:00:00+01:00',
        ]);
        E2eTestClock::apply($this->app);

        $account = Account::factory()->create();
        $rule = RecurringTransaction::query()->create([
            'account_id' => $account->id,
            'type' => 'deposit',
            'amount_minor' => 100,
            'frequency' => 'weekly',
            'interval' => 1,
            'weekday' => CarbonImmutable::MONDAY,
            'starts_on' => '2026-01-05',
            'next_run_on' => '2026-01-05',
            'is_active' => true,
        ]);

        $service = app(RecurringTransactionService::class);

        $this->assertSame(5, $service->runDue());
        $this->assertSame(0, $service->runDue());
        $this->assertDatabaseCount('recurring_transaction_runs', 5);
        $this->assertDatabaseCount('transactions', 5);
        $this->assertDatabaseMissing('recurring_transaction_runs', ['scheduled_for' => '2026-02-09']);
        $this->assertSame('2026-02-09', $rule->fresh()?->next_run_on->toDateString());
    }

    public function test_weekly_schedule_remains_stable_across_vienna_dst_transition(): void
    {
        config([
            'pomobo.timezone' => 'Europe/Vienna',
            'pomobo.e2e_test_now' => '2026-03-30T12:00:00+02:00',
        ]);
        E2eTestClock::apply($this->app);

        $account = Account::factory()->create();
        $rule = RecurringTransaction::query()->create([
            'account_id' => $account->id,
            'type' => 'deposit',
            'amount_minor' => 100,
            'frequency' => 'weekly',
            'interval' => 1,
            'weekday' => CarbonImmutable::MONDAY,
            'starts_on' => '2026-03-23',
            'next_run_on' => '2026-03-23',
            'is_active' => true,
        ]);

        $this->assertSame(2, app(RecurringTransactionService::class)->runDue());
        $this->assertDatabaseHas('recurring_transaction_runs', ['scheduled_for' => '2026-03-23 00:00:00']);
        $this->assertDatabaseHas('recurring_transaction_runs', ['scheduled_for' => '2026-03-30 00:00:00']);
        $this->assertDatabaseMissing('recurring_transaction_runs', ['scheduled_for' => '2026-04-06 00:00:00']);
        $this->assertSame('2026-04-06', $rule->fresh()?->next_run_on->toDateString());
    }

    public function test_month_day_is_clamped_to_last_day(): void
    {
        $account = Account::factory()->create();
        $rule = RecurringTransaction::query()->create([
            'account_id' => $account->id, 'type' => 'withdrawal', 'amount_minor' => 50,
            'frequency' => 'monthly', 'interval' => 1, 'month_day' => 31,
            'starts_on' => '2026-01-31', 'next_run_on' => '2026-01-31', 'is_active' => true,
        ]);

        app(RecurringTransactionService::class)->runDue(CarbonImmutable::parse('2026-02-28'));

        $freshRule = $rule->fresh();

        $this->assertInstanceOf(RecurringTransaction::class, $freshRule);
        $this->assertDatabaseCount('transactions', 2);
        $this->assertSame('2026-03-31', $freshRule->next_run_on->toDateString());
        $this->assertSame(-100, app(BalanceService::class)->forAccount($account));
    }

    public function test_inactive_and_ended_rules_do_not_run(): void
    {
        $account = Account::factory()->create();
        RecurringTransaction::query()->create([
            'account_id' => $account->id, 'type' => 'deposit', 'amount_minor' => 100,
            'frequency' => 'weekly', 'interval' => 2, 'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-10', 'next_run_on' => '2026-01-15', 'is_active' => true,
        ]);
        RecurringTransaction::query()->create([
            'account_id' => $account->id, 'type' => 'deposit', 'amount_minor' => 100,
            'frequency' => 'daily', 'interval' => 1, 'starts_on' => '2026-01-01',
            'next_run_on' => '2026-01-01', 'is_active' => false,
        ]);

        $this->assertSame(0, app(RecurringTransactionService::class)->runDue(CarbonImmutable::parse('2026-02-01')));
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_a_broken_rule_does_not_hold_the_runner_loop(): void
    {
        $account = Account::factory()->create();
        RecurringTransaction::query()->create([
            'account_id' => $account->id,
            'type' => 'deposit',
            'amount_minor' => 100,
            'frequency' => 'bad',
            'interval' => 1,
            'starts_on' => '2026-01-01',
            'next_run_on' => '2026-01-01',
            'is_active' => true,
        ]);

        $this->assertSame(0, app(RecurringTransactionService::class)->runDue(CarbonImmutable::parse('2026-01-01')));
        $this->assertDatabaseCount('transactions', 0);
    }
}
