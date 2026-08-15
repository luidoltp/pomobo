<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\MoneyParser;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class MoneyFormatTest extends TestCase
{
    use DatabaseMigrations;

    public function test_german_euro_amounts_are_formatted_from_integer_minor_units(): void
    {
        app()->setLocale('de');

        $money = app(MoneyParser::class);

        $this->assertSame('€ 50,00', $money->format(5000));
        $this->assertSame('-€ 2,99', $money->format(-299));
        $this->assertSame('€ 0,00', $money->format(0));
        $this->assertSame('€ 0,05', $money->format(5));
        $this->assertSame('-€ 0,05', $money->format(-5));
    }

    public function test_english_euro_amounts_are_formatted_from_integer_minor_units(): void
    {
        app()->setLocale('en');

        $money = app(MoneyParser::class);

        $this->assertSame('€50.00', $money->format(5000));
        $this->assertSame('-€2.99', $money->format(-299));
        $this->assertSame('€0.00', $money->format(0));
        $this->assertSame('€0.05', $money->format(5));
        $this->assertSame('-€0.05', $money->format(-5));
    }

    public function test_euro_formatting_follows_application_locale_changes(): void
    {
        $money = app(MoneyParser::class);

        app()->setLocale('en');
        $this->assertSame('€50.00', $money->format(5000));

        app()->setLocale('de');
        $this->assertSame('€ 50,00', $money->format(5000));

        app()->setLocale('en');
        $this->assertSame('€50.00', $money->format(5000));
    }

    public function test_new_money_format_is_used_across_user_pages(): void
    {
        $admin = User::factory()->admin()->create(['locale' => 'de']);
        $account = Account::factory()->create(['currency' => 'EUR']);
        AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $admin->id, 'access' => 'write']);
        $transaction = app(TransactionService::class)->book($account, 'deposit', 5000, 'Start', $admin, 'web');
        RecurringTransaction::query()->create([
            'account_id' => $account->id, 'type' => 'withdrawal', 'amount_minor' => 299,
            'note' => 'Abo', 'frequency' => 'monthly', 'interval' => 1,
            'starts_on' => '2026-09-01', 'next_run_on' => '2026-09-01', 'is_active' => true,
        ]);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('€ 50,00');
        $this->actingAs($admin)->get(route('accounts.show', $account))
            ->assertOk()->assertSee('€ 50,00')->assertDontSee('50,00 EUR')->assertDontSee('data-current-balance=', false);
        $this->actingAs($admin)->get(route('transactions.create', $account))
            ->assertOk()->assertSee('data-current-balance="5000"', false)->assertSee('Neuer Kontostand nach Buchung:');
        $this->actingAs($admin)->get(route('transactions.show', [$account, $transaction]))
            ->assertOk()->assertSee('€ 50,00')->assertSee($transaction->occurred_at->format('d.m.Y H:i'));
        $this->actingAs($admin)->get(route('admin.recurring.index'))
            ->assertOk()->assertSee('-€ 2,99')->assertDontSee('2,99 EUR');
    }
}
