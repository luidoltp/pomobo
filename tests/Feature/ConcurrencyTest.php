<?php

namespace Tests\Feature;

use App\Exceptions\StaleTransactionRevisionException;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\BalanceService;
use App\Services\RecurringTransactionService;
use App\Services\TransactionRevisionService;
use App\Services\TransactionService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class ConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_concurrent_api_requests_with_the_same_idempotency_key_create_one_transaction(): void
    {
        $this->requireMariaDb();

        $admin = User::factory()->admin()->create();
        $account = Account::factory()->create();
        [$token] = app(ApiTokenService::class)->issue('parallel writer', $admin, [$account->id => 'write']);
        $payload = ['type' => 'deposit', 'amount_minor' => 1234, 'note' => 'Parallel API'];

        $request = function () use ($account, $token, $payload): array {
            $freshAccount = Account::query()->findOrFail($account->id);
            $freshToken = ApiToken::query()->with('permissions')->findOrFail($token->id);
            $httpRequest = Request::create(
                '/api/v1/accounts/'.$freshAccount->id.'/transactions',
                'POST',
                $payload,
            );
            $httpRequest->headers->set('Idempotency-Key', 'parallel-same-key');
            $httpRequest->attributes->set('api_token', $freshToken);

            $response = app(TransactionController::class)->store(
                $httpRequest,
                $freshAccount,
                app(TransactionService::class),
                app(BalanceService::class),
            );

            return [
                'status' => $response->getStatusCode(),
                'body' => json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR),
            ];
        };

        $results = $this->runConcurrently([$request, $request]);

        $this->assertSame([201, 201], array_column($results, 'status'));
        $this->assertSame(
            $results[0]['body']['data']['id'],
            $results[1]['body']['data']['id'],
        );
        $this->assertDatabaseCount('api_idempotency', 1);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertSame(
            1234,
            app(BalanceService::class)->forAccount(Account::query()->findOrFail($account->id)),
        );
    }

    public function test_concurrent_recurring_runners_create_one_transaction_for_one_due_date(): void
    {
        $this->requireMariaDb();

        $account = Account::factory()->create();
        RecurringTransaction::query()->create([
            'account_id' => $account->id,
            'type' => 'deposit',
            'amount_minor' => 500,
            'note' => 'Parallel recurring',
            'frequency' => 'weekly',
            'interval' => 1,
            'weekday' => 1,
            'starts_on' => '2026-01-05',
            'next_run_on' => '2026-01-05',
            'is_active' => true,
        ]);
        $today = CarbonImmutable::parse('2026-01-05');

        $runner = fn (): int => app(RecurringTransactionService::class)->runDue($today);

        $results = $this->runConcurrently([$runner, $runner]);
        sort($results);

        $this->assertSame([0, 1], $results);
        $this->assertDatabaseCount('recurring_transaction_runs', 1);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertSame(
            500,
            app(BalanceService::class)->forAccount(Account::query()->findOrFail($account->id)),
        );
    }

    public function test_concurrent_corrections_use_optimistic_locking(): void
    {
        $this->requireMariaDb();

        $writer = User::factory()->create();
        $account = Account::factory()->create();
        $transaction = app(TransactionService::class)->book(
            $account,
            'deposit',
            1000,
            'Parallel correction',
            $writer,
            'web',
        );

        $runner = function () use ($transaction, $writer): string {
            try {
                app(TransactionRevisionService::class)->correct(
                    Transaction::query()->findOrFail($transaction->id),
                    User::query()->findOrFail($writer->id),
                    900,
                    'Winner',
                    0,
                );

                return 'updated';
            } catch (StaleTransactionRevisionException) {
                return 'stale';
            }
        };

        $results = $this->runConcurrently([$runner, $runner]);
        sort($results);

        $this->assertSame(['stale', 'updated'], $results);
        $this->assertDatabaseCount('transaction_revisions', 1);
        $this->assertSame(900, Transaction::query()->findOrFail($transaction->id)->effective_amount_minor);
    }

    private function requireMariaDb(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped(
                'SQLite serializes competing writes at file level; the real parallel race is verified against MariaDB.',
            );
        }
    }

    /**
     * Start child processes behind an IPC barrier and release them together.
     *
     * @param  list<Closure(): mixed>  $jobs
     * @return list<mixed>
     */
    private function runConcurrently(array $jobs): array
    {
        DB::disconnect();

        $pairs = [];
        foreach ($jobs as $_job) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            if ($pair === false) {
                throw new RuntimeException('Unable to create an IPC socket pair.');
            }
            $pairs[] = $pair;
        }

        $pids = [];
        foreach ($jobs as $index => $job) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                throw new RuntimeException('Unable to fork a concurrency worker.');
            }

            if ($pid === 0) {
                foreach ($pairs as $pairIndex => $pair) {
                    if (is_resource($pair[0])) {
                        fclose($pair[0]);
                    }
                    if ($pairIndex !== $index && is_resource($pair[1])) {
                        fclose($pair[1]);
                    }
                }

                DB::purge();
                fread($pairs[$index][1], 1);

                try {
                    $message = ['ok' => true, 'result' => $job()];
                } catch (Throwable $exception) {
                    $message = [
                        'ok' => false,
                        'error' => $exception::class.': '.$exception->getMessage(),
                    ];
                }

                fwrite($pairs[$index][1], json_encode($message, JSON_THROW_ON_ERROR));
                fclose($pairs[$index][1]);
                exit(0);
            }

            $pids[] = $pid;
            fclose($pairs[$index][1]);
        }

        foreach ($pairs as $pair) {
            fwrite($pair[0], '1');
        }

        $results = [];
        foreach ($pairs as $index => $pair) {
            stream_set_timeout($pair[0], 30);
            $payload = stream_get_contents($pair[0]);
            fclose($pair[0]);

            pcntl_waitpid($pids[$index], $status);
            $this->assertTrue(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0);
            $this->assertNotFalse($payload);

            $message = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
            $this->assertTrue($message['ok'], $message['error'] ?? 'Concurrency worker failed.');
            $results[] = $message['result'];
        }

        DB::purge();
        DB::reconnect();

        return $results;
    }
}
