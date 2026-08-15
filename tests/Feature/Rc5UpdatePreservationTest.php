<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\AuditLog;
use App\Models\RecurringTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserAccountPreference;
use App\Services\ApiTokenService;
use App\Services\BalanceService;
use App\Services\TransactionRevisionService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Rc5UpdatePreservationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_rc5_like_data_and_locales_survive_transaction_lock_migration(): void
    {
        Setting::query()->whereKey('language')->update(['value' => 'de']);
        $admin = User::factory()->admin()->create(['username' => 'admin', 'locale' => 'de', 'theme' => 'purple']);
        $john = User::factory()->create(['username' => 'john', 'locale' => 'de']);
        $jane = User::factory()->create(['username' => 'jane', 'locale' => 'en']);
        $primary = Account::factory()->create(['name' => 'RC5 primary']);
        $secondary = Account::factory()->create(['name' => 'RC5 secondary']);

        AccountPermission::query()->create(['account_id' => $primary->id, 'user_id' => $john->id, 'access' => 'write']);
        AccountPermission::query()->create(['account_id' => $secondary->id, 'user_id' => $jane->id, 'access' => 'read']);
        UserAccountPreference::query()->create(['user_id' => $john->id, 'account_id' => $secondary->id, 'position' => 0]);
        UserAccountPreference::query()->create(['user_id' => $john->id, 'account_id' => $primary->id, 'position' => 1]);

        $transactions = app(TransactionService::class);
        $corrected = $transactions->book($primary, 'deposit', 2400, 'RC5 income', $john, 'web');
        app(TransactionRevisionService::class)->correct($corrected, $john, 2100, 'RC5 corrected income', 0);
        $transactions->book($primary, 'withdrawal', 600, 'RC5 expense', $john, 'web');

        [$token, $plainToken] = app(ApiTokenService::class)->issue(
            'RC5 token',
            $admin,
            [$primary->id => 'write', $secondary->id => 'read'],
        );
        $rule = RecurringTransaction::query()->create([
            'account_id' => $primary->id,
            'type' => 'deposit',
            'amount_minor' => 500,
            'note' => 'RC5 recurring rule',
            'frequency' => 'weekly',
            'interval' => 1,
            'weekday' => 1,
            'starts_on' => '2026-08-03',
            'next_run_on' => '2026-08-10',
            'is_active' => true,
        ]);
        $audit = AuditLog::query()->create([
            'actor_user_id' => $admin->id,
            'event' => 'rc5.preservation',
            'subject_type' => $primary->getMorphClass(),
            'subject_id' => (string) $primary->id,
            'metadata' => ['source' => 'synthetic-rc5'],
        ]);

        $balance = app(BalanceService::class)->forAccount($primary);
        $counts = [
            'users' => 3,
            'accounts' => 2,
            'account_permissions' => 2,
            'user_account_preferences' => 2,
            'transactions' => 2,
            'transaction_revisions' => 1,
            'api_tokens' => 1,
            'api_token_permissions' => 2,
            'recurring_transactions' => 1,
            'audit_logs' => AuditLog::query()->count(),
        ];

        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 1, '--force' => true]));
        $this->assertFalse(Schema::hasColumn('accounts', 'transaction_lock_after_days'));
        $this->assertFalse(Schema::hasColumn('transactions', 'lock_state'));
        foreach ($counts as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        $this->assertSame('de', Setting::query()->findOrFail('language')->value);
        $this->assertSame('de', User::query()->findOrFail($john->id)->locale);
        $this->assertSame('en', User::query()->findOrFail($jane->id)->locale);

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTrue(Schema::hasColumn('accounts', 'transaction_lock_after_days'));
        $this->assertTrue(Schema::hasColumn('transactions', 'lock_state'));
        foreach ($counts as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }

        $freshPrimary = Account::query()->findOrFail($primary->id);
        $this->assertNull($freshPrimary->transaction_lock_after_days);
        $this->assertSame(1500, $balance);
        $this->assertSame($balance, app(BalanceService::class)->forAccount($freshPrimary));
        $this->assertDatabaseHas('transactions', [
            'id' => $corrected->id,
            'lock_state' => null,
            'locked_at' => null,
            'locked_by_user_id' => null,
        ]);
        $this->assertDatabaseHas('transaction_revisions', [
            'transaction_id' => $corrected->id,
            'new_amount_minor' => 2100,
        ]);
        $this->assertSame('de', Setting::query()->findOrFail('language')->value);
        $this->assertSame('de', User::query()->findOrFail($john->id)->locale);
        $this->assertSame('en', User::query()->findOrFail($jane->id)->locale);
        $this->assertSame('purple', User::query()->findOrFail($admin->id)->colorProfile?->slug);
        $this->assertSame([$secondary->id, $primary->id], UserAccountPreference::query()
            ->where('user_id', $john->id)->orderBy('position')->pluck('account_id')->all());
        $this->assertSame($rule->id, RecurringTransaction::query()->firstOrFail()->id);
        $this->assertSame($audit->id, AuditLog::query()->where('event', 'rc5.preservation')->firstOrFail()->id);

        $authenticated = app(ApiTokenService::class)->authenticate($plainToken);
        $this->assertNotNull($authenticated);
        $this->assertSame($token->id, $authenticated->id);
        $this->assertTrue($authenticated->canAccess($freshPrimary, 'write'));
    }
}
