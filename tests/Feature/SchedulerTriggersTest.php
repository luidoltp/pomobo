<?php

namespace Tests\Feature;

use App\Http\Middleware\RunOpportunisticScheduler;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Services\OpportunisticScheduler;
use App\Services\RecurringTransactionService;
use App\Services\TransactionLockService;
use App\Services\WebCronKeyService;
use App\Support\E2eTestClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SchedulerTriggersTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $stateDirectories = [];

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        foreach ($this->stateDirectories as $directory) {
            File::deleteDirectory($directory);
        }

        parent::tearDown();
    }

    public function test_web_cron_rejects_missing_and_wrong_keys_and_runs_due_once(): void
    {
        CarbonImmutable::setTestNow('2026-08-09 14:00:00');
        $account = Account::factory()->create();
        $this->rule($account, '2026-08-09');

        if (! defined('POMOBO_WEB_CRON_ENTRY')) {
            define('POMOBO_WEB_CRON_ENTRY', true);
        }

        $keys = app(WebCronKeyService::class);
        $valid = $keys->current();

        $this->get('/internal/web-cron')->assertNotFound();
        $this->get('/internal/web-cron?key='.str_repeat('x', 43))->assertNotFound();

        $this->get('/internal/web-cron?key='.urlencode($valid))
            ->assertOk()
            ->assertJson(['status' => 'ok', 'processed' => 1])
            ->assertHeader('cache-control', 'no-store, private');

        $this->get('/internal/web-cron?key='.urlencode($valid))
            ->assertOk()
            ->assertJson(['status' => 'ok', 'processed' => 0]);

        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('recurring_transaction_runs', 1);
        $transaction = Transaction::query()->firstOrFail();
        $this->assertSame('Automatic', $transaction->creatorLabel());
        $this->assertSame('2026-08-09', $transaction->occurred_at->toDateString());
    }

    public function test_regenerating_web_cron_key_invalidates_the_previous_url(): void
    {
        $admin = User::factory()->admin()->create();
        $keys = app(WebCronKeyService::class);
        $old = $keys->current();

        $this->actingAs($admin)->post(route('admin.settings.web-cron-key'))->assertRedirect();
        $new = $keys->current();

        $this->assertNotSame($old, $new);
        $this->assertFalse($keys->matches($old));
        $this->assertTrue($keys->matches($new));
        $this->assertDatabaseHas('audit_logs', ['event' => 'web_cron.key_regenerated']);
    }

    public function test_opportunistic_web_and_api_requests_catch_up_due_transactions(): void
    {
        CarbonImmutable::setTestNow('2026-08-09 14:00:00');
        config(['installation.installed' => true]);
        $account = Account::factory()->create();

        $first = $this->rule($account, '2026-08-09', 'Normaler Request');
        $this->useFreshStateDirectory();
        app(RunOpportunisticScheduler::class)->terminate(
            Request::create('/dashboard', 'GET'),
            new Response,
        );

        $this->assertDatabaseHas('recurring_transaction_runs', ['recurring_transaction_id' => $first->id]);

        $second = $this->rule($account, '2026-08-09', 'API Request');
        $this->useFreshStateDirectory();
        app(RunOpportunisticScheduler::class)->terminate(
            Request::create('/api/v1/accounts', 'GET'),
            new Response,
        );

        $this->assertDatabaseHas('recurring_transaction_runs', ['recurring_transaction_id' => $second->id]);
        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_fast_path_skips_database_scheduler_scan_within_one_minute(): void
    {
        $directory = $this->useFreshStateDirectory();
        $recurring = $this->createMock(RecurringTransactionService::class);
        $recurring->expects($this->once())->method('runDue')->willReturn(0);
        $locks = $this->createMock(TransactionLockService::class);
        $locks->expects($this->once())->method('lockAllDue')->willReturn(0);
        $scheduler = new OpportunisticScheduler($recurring, $locks);

        $this->assertTrue($scheduler->runIfDue());
        $this->assertFileExists($directory.'/pomobo-recurring-check.timestamp');
        $this->assertFalse($scheduler->runIfDue());
    }

    public function test_controlled_e2e_clock_disables_opportunistic_scheduler(): void
    {
        config([
            'installation.installed' => true,
            'pomobo.timezone' => 'Europe/Vienna',
            'pomobo.e2e_test_now' => '2026-01-05T12:00:00+01:00',
        ]);
        E2eTestClock::apply($this->app);

        $account = Account::factory()->create();
        $this->rule($account, '2026-01-05');
        $directory = $this->useFreshStateDirectory();

        app(RunOpportunisticScheduler::class)->terminate(
            Request::create('/dashboard', 'GET'),
            new Response,
        );

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('recurring_transaction_runs', 0);
        $this->assertFileDoesNotExist($directory.'/pomobo-recurring-check.timestamp');
    }

    public function test_future_rules_are_not_created_and_all_three_triggers_still_create_exactly_one(): void
    {
        CarbonImmutable::setTestNow('2026-08-09 14:00:00');
        config(['installation.installed' => true]);
        $account = Account::factory()->create();
        $this->rule($account, '2026-08-09', 'Einmalig');
        $this->rule($account, '2026-08-10', 'Zukunft');

        $this->assertSame(0, Artisan::call('pomobo:run-recurring'));

        if (! defined('POMOBO_WEB_CRON_ENTRY')) {
            define('POMOBO_WEB_CRON_ENTRY', true);
        }
        $key = app(WebCronKeyService::class)->current();
        $this->get('/internal/web-cron?key='.urlencode($key))
            ->assertOk()
            ->assertJsonPath('processed', 0);

        $this->useFreshStateDirectory();
        app(RunOpportunisticScheduler::class)->terminate(
            Request::create('/api/v1/accounts', 'GET'),
            new Response,
        );

        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('recurring_transaction_runs', 1);
        $this->assertDatabaseHas('transactions', ['note' => 'Einmalig', 'source' => 'recurring']);
        $this->assertDatabaseMissing('transactions', ['note' => 'Zukunft']);
    }

    private function rule(Account $account, string $nextRunOn, string $note = 'Taschengeld'): RecurringTransaction
    {
        return RecurringTransaction::query()->create([
            'account_id' => $account->id,
            'type' => 'deposit',
            'amount_minor' => 500,
            'note' => $note,
            'frequency' => 'weekly',
            'interval' => 1,
            'weekday' => 0,
            'starts_on' => $nextRunOn,
            'next_run_on' => $nextRunOn,
            'is_active' => true,
        ]);
    }

    private function useFreshStateDirectory(): string
    {
        $directory = storage_path('framework/testing/scheduler-'.Str::uuid());
        File::makeDirectory($directory, 0700, true);
        $this->stateDirectories[] = $directory;
        config(['pomobo.scheduler_state_path' => $directory]);

        return $directory;
    }
}
