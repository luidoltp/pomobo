<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\RecurringTransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecurringDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_deletes_rule_without_deleting_generated_transactions_or_changing_balance(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $account = Account::factory()->create();
        $rule = RecurringTransaction::query()->create([
            'account_id' => $account->id, 'type' => 'deposit', 'amount_minor' => 250,
            'frequency' => 'weekly', 'interval' => 1, 'weekday' => 1,
            'starts_on' => '2026-01-05', 'next_run_on' => '2026-01-05', 'is_active' => true,
        ]);
        app(RecurringTransactionService::class)->runDue(CarbonImmutable::parse('2026-01-12'));
        $balance = app(BalanceService::class)->forAccount($account);
        $this->assertDatabaseCount('transactions', 2);

        $this->actingAs($admin)->delete(route('admin.recurring.destroy', $rule))
            ->assertRedirect(route('admin.recurring.index'))
            ->assertSessionHas('status', __('ui.recurring.deleted'));

        $this->assertDatabaseMissing('recurring_transactions', ['id' => $rule->id]);
        $this->assertDatabaseCount('transactions', 2);
        $this->assertSame($balance, app(BalanceService::class)->forAccount($account));
        $audit = AuditLog::query()->where('event', 'recurring.deleted')->firstOrFail();
        $this->assertSame($admin->id, $audit->actor_user_id);
        $metadata = $audit->metadata;
        $this->assertIsArray($metadata);
        $this->assertSame($rule->id, $metadata['rule_id']);
        $this->assertSame($account->id, $metadata['account_id']);
        $this->assertSame(250, $metadata['amount_minor']);
        $this->assertSame('weekly', $metadata['frequency']);
        $this->assertSame('2026-01-19', $metadata['next_run_on']);
    }

    public function test_non_admin_cannot_delete_recurring_rule(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $account = Account::factory()->create();
        $rule = RecurringTransaction::query()->create([
            'account_id' => $account->id, 'type' => 'deposit', 'amount_minor' => 100,
            'frequency' => 'daily', 'interval' => 1, 'starts_on' => '2026-01-01',
            'next_run_on' => '2026-01-01', 'is_active' => true,
        ]);
        $this->actingAs($user)->delete(route('admin.recurring.destroy', $rule))->assertForbidden();
        $this->assertDatabaseHas('recurring_transactions', ['id' => $rule->id]);
    }
}
