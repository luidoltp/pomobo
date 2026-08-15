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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Rc4UpdatePreservationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_rc4_business_data_survives_locale_migration_without_reinstallation(): void
    {
        $adminPassword = 'Preservation-Admin-2026';
        $userPassword = 'Preservation-User-2026';
        $admin = User::factory()->admin()->create([
            'username' => 'preservation_admin',
            'password' => $adminPassword,
            'theme' => 'purple',
        ]);
        $user = User::factory()->create([
            'username' => 'preservation_user',
            'password' => $userPassword,
        ]);
        $primary = Account::factory()->create(['name' => 'Primary account']);
        $secondary = Account::factory()->create(['name' => 'Secondary account']);
        AccountPermission::query()->create([
            'account_id' => $primary->id, 'user_id' => $user->id, 'access' => 'write',
        ]);
        AccountPermission::query()->create([
            'account_id' => $secondary->id, 'user_id' => $user->id, 'access' => 'read',
        ]);
        UserAccountPreference::query()->create([
            'user_id' => $user->id, 'account_id' => $secondary->id, 'position' => 0,
        ]);
        UserAccountPreference::query()->create([
            'user_id' => $user->id, 'account_id' => $primary->id, 'position' => 1,
        ]);

        $transactions = app(TransactionService::class);
        $revisions = app(TransactionRevisionService::class);
        $corrected = $transactions->book($primary, 'deposit', 1200, 'Before update', $admin, 'web');
        $revisions->correct($corrected, $admin, 1100, 'Corrected before update', 0);
        $transactions->book($primary, 'withdrawal', 100, 'Existing expense', $user, 'web');
        $transactions->book($secondary, 'deposit', 750, 'Secondary balance', $admin, 'web');

        [$token, $plainToken] = app(ApiTokenService::class)->issue(
            'Preserved API token',
            $admin,
            [$primary->id => 'write', $secondary->id => 'read'],
        );
        $rule = RecurringTransaction::query()->create([
            'account_id' => $primary->id,
            'type' => 'deposit',
            'amount_minor' => 500,
            'note' => 'Preserved schedule',
            'frequency' => 'weekly',
            'interval' => 1,
            'weekday' => 1,
            'starts_on' => '2026-08-03',
            'next_run_on' => '2026-08-10',
            'is_active' => true,
        ]);
        Setting::query()->whereKey('application_name')->update(['value' => 'Preserved Pomobo']);
        $audit = AuditLog::query()->create([
            'actor_user_id' => $admin->id,
            'event' => 'preservation.marker',
            'subject_type' => $primary->getMorphClass(),
            'subject_id' => (string) $primary->id,
            'metadata' => ['marker' => 'unchanged'],
        ]);

        $adminHash = $admin->password;
        $userHash = $user->password;
        $primaryBalance = app(BalanceService::class)->forAccount($primary);
        $secondaryBalance = app(BalanceService::class)->forAccount($secondary);
        $transactionIds = $primary->transactions()->orderBy('id')->pluck('id')->all();
        $auditCount = AuditLog::query()->count();
        $settingCount = Setting::query()->count();

        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 2, '--force' => true]));
        $this->assertFalse(Schema::hasColumn('users', 'locale'));
        $this->assertTrue(Schema::hasTable('color_profiles'));
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('accounts', 2);
        $this->assertDatabaseCount('account_permissions', 2);
        $this->assertDatabaseCount('user_account_preferences', 2);
        $this->assertDatabaseCount('transactions', 3);
        $this->assertDatabaseCount('transaction_revisions', 1);
        $this->assertDatabaseCount('api_tokens', 1);
        $this->assertDatabaseCount('api_token_permissions', 2);
        $this->assertDatabaseCount('recurring_transactions', 1);
        $this->assertDatabaseCount('audit_logs', $auditCount);
        $this->assertDatabaseCount('settings', $settingCount);

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTrue(Schema::hasColumn('users', 'locale'));

        $freshAdmin = User::query()->findOrFail($admin->id);
        $freshUser = User::query()->findOrFail($user->id);
        $freshPrimary = Account::query()->findOrFail($primary->id);
        $freshSecondary = Account::query()->findOrFail($secondary->id);
        $this->assertSame($adminHash, $freshAdmin->password);
        $this->assertSame($userHash, $freshUser->password);
        $this->assertTrue(Hash::check($adminPassword, $freshAdmin->password));
        $this->assertTrue(Hash::check($userPassword, $freshUser->password));
        $this->assertNull($freshAdmin->locale);
        $this->assertNull($freshUser->locale);
        $this->assertSame('purple', $freshAdmin->colorProfile?->slug);
        $this->assertSame($primaryBalance, app(BalanceService::class)->forAccount($freshPrimary));
        $this->assertSame($secondaryBalance, app(BalanceService::class)->forAccount($freshSecondary));
        $this->assertSame($transactionIds, $freshPrimary->transactions()->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseHas('transaction_revisions', [
            'transaction_id' => $corrected->id, 'new_amount_minor' => 1100, 'new_note' => 'Corrected before update',
        ]);
        $this->assertDatabaseHas('account_permissions', [
            'account_id' => $primary->id, 'user_id' => $user->id, 'access' => 'write',
        ]);
        $this->assertDatabaseHas('account_permissions', [
            'account_id' => $secondary->id, 'user_id' => $user->id, 'access' => 'read',
        ]);
        $this->assertSame(
            [$secondary->id, $primary->id],
            UserAccountPreference::query()->where('user_id', $user->id)->orderBy('position')->pluck('account_id')->all(),
        );

        $authenticatedToken = app(ApiTokenService::class)->authenticate($plainToken);
        $this->assertNotNull($authenticatedToken);
        $this->assertSame($token->id, $authenticatedToken->id);
        $this->assertTrue($authenticatedToken->canAccess($freshPrimary, 'write'));
        $this->assertTrue($authenticatedToken->canAccess($freshSecondary, 'read'));
        $this->assertSame($rule->id, RecurringTransaction::query()->firstOrFail()->id);
        $this->assertSame('Preserved Pomobo', Setting::query()->findOrFail('application_name')->value);
        $this->assertSame($audit->id, AuditLog::query()->where('event', 'preservation.marker')->firstOrFail()->id);
        $this->assertSame(['marker' => 'unchanged'], AuditLog::query()->findOrFail($audit->id)->metadata);
    }
}
