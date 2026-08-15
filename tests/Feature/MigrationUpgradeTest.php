<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\ApiToken;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\TransactionRevisionService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationUpgradeTest extends TestCase
{
    use DatabaseMigrations;

    public function test_existing_transactions_keep_their_balance_and_gain_identical_effective_state(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 4, '--force' => true]));
        $this->assertFalse(Schema::hasColumn('transactions', 'effective_amount_minor'));

        $user = User::factory()->create();
        $account = Account::factory()->create();
        $now = now();
        $depositId = DB::table('transactions')->insertGetId([
            'account_id' => $account->id,
            'created_by_user_id' => $user->id,
            'type' => 'deposit',
            'amount_minor' => 1000,
            'note' => 'Bestehende Einzahlung',
            'occurred_at' => $now, 'source' => 'web', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('transactions')->insert([
            'account_id' => $account->id,
            'created_by_user_id' => $user->id,
            'type' => 'withdrawal',
            'amount_minor' => 250,
            'note' => 'Bestehende Ausgabe',
            'occurred_at' => $now, 'source' => 'web', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $this->assertSame(750, (int) DB::table('transactions')->selectRaw("SUM(CASE WHEN type = 'deposit' THEN amount_minor ELSE -amount_minor END) AS balance")->value('balance'));

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $upgraded = DB::table('transactions')->where('id', $depositId)->first();
        $this->assertNotNull($upgraded);
        $this->assertSame(1000, (int) $upgraded->effective_amount_minor);
        $this->assertSame('Bestehende Einzahlung', $upgraded->effective_note);
        $this->assertSame(750, app(BalanceService::class)->forAccount($account->fresh() ?? $account));
        $this->assertSame('pomobo-turquoise', User::query()->findOrFail($user->id)->theme);
        $this->assertSame('pomobo-turquoise', User::query()->findOrFail($user->id)->colorProfile?->slug);
        $this->assertTrue(Schema::hasTable('transaction_revisions'));
    }

    public function test_iteration_upgrade_preserves_all_existing_business_records(): void
    {
        $user = User::factory()->create(['theme' => 'purple']);
        $account = Account::factory()->create();
        AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $user->id, 'access' => 'write']);
        $transaction = app(TransactionService::class)->book($account, 'deposit', 1200, 'Vor Upgrade', $user, 'web');
        app(TransactionRevisionService::class)->correct($transaction, $user, 1100, 'Korrigiert', 0);
        ApiToken::query()->create([
            'name' => 'Upgrade Token', 'token_hash' => hash('sha256', 'upgrade-token'),
            'prefix' => 'upgrade', 'created_by_user_id' => $user->id,
        ]);
        RecurringTransaction::query()->create([
            'account_id' => $account->id, 'type' => 'deposit', 'amount_minor' => 500,
            'note' => 'Regel', 'frequency' => 'monthly', 'interval' => 1,
            'starts_on' => '2026-09-01', 'next_run_on' => '2026-09-01', 'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 3, '--force' => true]));
        $this->assertFalse(Schema::hasTable('color_profiles'));
        $this->assertFalse(Schema::hasColumn('users', 'locale'));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('accounts', 1);
        $this->assertDatabaseCount('account_permissions', 1);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('transaction_revisions', 1);
        $this->assertDatabaseCount('api_tokens', 1);
        $this->assertDatabaseCount('recurring_transactions', 1);

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('accounts', 1);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('transaction_revisions', 1);
        $this->assertDatabaseCount('api_tokens', 1);
        $this->assertDatabaseCount('recurring_transactions', 1);
        $this->assertSame('purple', User::query()->findOrFail($user->id)->colorProfile?->slug);
        $this->assertNull(User::query()->findOrFail($user->id)->locale);
        $this->assertSame(1100, app(BalanceService::class)->forAccount($account));
    }
}
