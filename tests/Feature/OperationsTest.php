<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\ApiIdempotency;
use App\Models\RecurringTransaction;
use App\Models\Setting;
use App\Models\TransactionRevision;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\BalanceService;
use App\Services\DatabaseBackupService;
use App\Services\InstallationResetService;
use App\Services\RecurringTransactionService;
use App\Services\TransactionRevisionService;
use App\Services\TransactionService;
use App\Services\WebCronKeyService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use PDO;
use Tests\TestCase;
use ZipArchive;

class OperationsTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::query()->updateOrCreate(['key' => 'language'], ['value' => 'de']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_admin_can_download_complete_database_backup_zip(): void
    {
        $admin = User::factory()->admin()->create();
        $normal = User::factory()->create();
        $account = Account::factory()->create(['name' => 'Backup Prüfkontο']);
        app(WebCronKeyService::class)->current();

        $this->actingAs($normal)->post(route('admin.backup'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.backup'))
            ->assertOk()
            ->assertDownload();

        $backup = app(DatabaseBackupService::class)->create();

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($backup['path']) === true);
            $manifestJson = $zip->getFromName('manifest.json');
            $this->assertIsString($manifestJson);
            $manifest = json_decode($manifestJson, true, flags: JSON_THROW_ON_ERROR);
            $driver = app('db')->connection()->getDriverName();
            $this->assertSame(config('pomobo.version'), $manifest['pomobo_version']);
            $this->assertSame($driver, $manifest['database_type']);
            $this->assertSame(config('pomobo.application_name'), $manifest['application_name']);
            $this->assertNotEmpty($manifest['migrations']);
            $this->assertStringNotContainsString((string) config('app.key'), $manifestJson);

            if ($driver === 'sqlite') {
                $directory = sys_get_temp_dir().'/pomobo-backup-test-'.bin2hex(random_bytes(6));
                mkdir($directory, 0700, true);
                $this->assertTrue($zip->extractTo($directory, ['pomobo.sqlite']));
                $snapshot = new PDO('sqlite:'.$directory.'/pomobo.sqlite');
                $statement = $snapshot->query('SELECT COUNT(*) FROM accounts');
                $this->assertNotFalse($statement);
                $this->assertSame(1, (int) $statement->fetchColumn());
                @unlink($directory.'/pomobo.sqlite');
                @rmdir($directory);
            } else {
                $dump = $zip->getFromName('pomobo.sql');
                $this->assertIsString($dump);
                $this->assertStringContainsString('CREATE TABLE', $dump);
                $this->assertStringContainsString('Backup Prüfkontο', $dump);
                $this->assertStringContainsString('INSERT INTO `accounts`', $dump);
            }
            $zip->close();
        } finally {
            @unlink($backup['path']);
        }
    }

    public function test_transaction_reset_preserves_master_data_and_moves_rules_into_future(): void
    {
        CarbonImmutable::setTestNow('2026-08-09 12:00:00');
        $admin = User::factory()->admin()->create(['theme' => 'purple']);
        $writer = User::factory()->create();
        $account = Account::factory()->create();
        AccountPermission::query()->create([
            'account_id' => $account->id,
            'user_id' => $writer->id,
            'access' => 'write',
        ]);
        Setting::query()->updateOrCreate(['key' => 'application_name'], ['value' => 'Familienkasse']);
        [$token] = app(ApiTokenService::class)->issue('Bleibt erhalten', $admin, [$account->id => 'write']);

        $rule = RecurringTransaction::query()->create([
            'account_id' => $account->id,
            'type' => 'deposit',
            'amount_minor' => 100,
            'note' => 'Automatisch',
            'frequency' => 'daily',
            'interval' => 1,
            'starts_on' => '2026-08-08',
            'next_run_on' => '2026-08-08',
            'is_active' => true,
        ]);
        app(RecurringTransactionService::class)->runDue(CarbonImmutable::parse('2026-08-09'));

        $manual = app(TransactionService::class)->book($account, 'withdrawal', 50, 'Manuell', $writer, 'web');
        app(TransactionRevisionService::class)->correct($manual, $writer, 25, 'Korrigiert', 0);
        ApiIdempotency::query()->create([
            'api_token_id' => $token->id,
            'idempotency_key' => 'reset-related',
            'request_hash' => hash('sha256', 'reset'),
            'transaction_id' => $manual->id,
            'response_body' => ['ok' => true],
            'response_status' => 201,
        ]);

        $this->actingAs($admin)->post(route('admin.reset.transactions'), [
            'current_password' => 'password-for-tests',
            'confirmation' => 'ALLE BUCHUNGEN LÖSCHEN',
        ])->assertRedirect();

        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame(0, TransactionRevision::query()->count());
        $this->assertDatabaseCount('recurring_transaction_runs', 0);
        $this->assertDatabaseCount('api_idempotency', 0);
        $this->assertSame(0, app(BalanceService::class)->forAccount($account));
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'theme' => 'purple']);
        $this->assertDatabaseHas('users', ['id' => $writer->id]);
        $this->assertDatabaseHas('accounts', ['id' => $account->id]);
        $this->assertDatabaseHas('account_permissions', ['account_id' => $account->id, 'user_id' => $writer->id]);
        $this->assertDatabaseHas('api_tokens', ['id' => $token->id]);
        $this->assertDatabaseHas('settings', ['key' => 'application_name', 'value' => 'Familienkasse']);
        $this->assertDatabaseHas('recurring_transactions', ['id' => $rule->id, 'is_active' => true]);
        $freshRule = $rule->fresh();
        $this->assertInstanceOf(RecurringTransaction::class, $freshRule);
        $this->assertSame('2026-08-10', $freshRule->next_run_on->toDateString());
        $this->assertDatabaseHas('audit_logs', ['event' => 'installation.transactions_reset']);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'transaction.created']);
    }

    public function test_reset_actions_require_admin_password_and_exact_phrase(): void
    {
        $admin = User::factory()->admin()->create();
        $normal = User::factory()->create();

        $this->actingAs($normal)->post(route('admin.reset.transactions'), [
            'current_password' => 'password-for-tests',
            'confirmation' => 'ALLE BUCHUNGEN LÖSCHEN',
        ])->assertForbidden();

        $this->actingAs($admin)->post(route('admin.reset.transactions'), [
            'current_password' => 'falsch',
            'confirmation' => 'ALLE BUCHUNGEN LÖSCHEN',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($admin)->post(route('admin.reset.transactions'), [
            'current_password' => 'password-for-tests',
            'confirmation' => 'ja',
        ])->assertSessionHasErrors('confirmation');
    }

    public function test_factory_reset_route_reauthenticates_invalidates_session_and_redirects_to_installer(): void
    {
        $admin = User::factory()->admin()->create();
        $reset = $this->createMock(InstallationResetService::class);
        $reset->expects($this->once())->method('factoryReset');
        app()->instance(InstallationResetService::class, $reset);

        $this->actingAs($admin)->post(route('admin.reset.factory'), [
            'current_password' => 'password-for-tests',
            'confirmation' => 'POMOBO ZURÜCKSETZEN',
        ])->assertRedirect('/install');

        $this->assertGuest();
    }
}
