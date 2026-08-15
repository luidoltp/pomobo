<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ApiIdempotency;
use App\Models\RecurringTransaction;
use App\Models\RecurringTransactionRun;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_schema_migrates_on_the_configured_database(): void
    {
        $this->assertContains(DB::connection()->getDriverName(), ['sqlite', 'mariadb']);

        foreach (['users', 'sessions', 'device_tokens', 'audit_logs', 'cache', 'jobs'] as $table) {
            $this->assertTrue(Schema::hasTable('accounts'));
            $this->assertTrue(Schema::hasTable('account_permissions'));
            $this->assertTrue(Schema::hasTable('transactions'));
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
            $this->assertTrue(Schema::hasTable('recurring_transactions'));
            $this->assertTrue(Schema::hasTable('recurring_transaction_runs'));
            $this->assertTrue(Schema::hasTable('api_tokens'));
            $this->assertTrue(Schema::hasTable('api_token_permissions'));
            $this->assertTrue(Schema::hasTable('api_idempotency'));
            $this->assertTrue(Schema::hasTable('settings'));
        }
    }

    public function test_api_idempotency_key_unique_constraint_is_enforced(): void
    {
        $admin = User::factory()->admin()->create();
        [$token] = app(ApiTokenService::class)->issue('constraint test', $admin, []);
        $attributes = [
            'api_token_id' => $token->id,
            'idempotency_key' => 'duplicate-key',
            'request_hash' => str_repeat('a', 64),
        ];

        ApiIdempotency::query()->create($attributes);

        $this->expectException(UniqueConstraintViolationException::class);
        ApiIdempotency::query()->create($attributes);
    }

    public function test_unique_constraint_failure_rolls_back_the_enclosing_transaction(): void
    {
        $admin = User::factory()->admin()->create();
        [$token] = app(ApiTokenService::class)->issue('rollback test', $admin, []);
        $attributes = [
            'api_token_id' => $token->id,
            'idempotency_key' => 'rollback-key',
            'request_hash' => str_repeat('b', 64),
        ];

        try {
            DB::transaction(function () use ($attributes): void {
                ApiIdempotency::query()->create($attributes);
                ApiIdempotency::query()->create($attributes);
            });
            $this->fail('The duplicate idempotency key should violate its unique constraint.');
        } catch (UniqueConstraintViolationException $exception) {
            $this->assertInstanceOf(UniqueConstraintViolationException::class, $exception);
        }

        $this->assertDatabaseMissing('api_idempotency', $attributes);
    }

    public function test_recurring_run_unique_constraint_is_enforced(): void
    {
        $account = Account::factory()->create();
        $rule = RecurringTransaction::query()->create([
            'account_id' => $account->id,
            'type' => 'deposit',
            'amount_minor' => 100,
            'frequency' => 'daily',
            'interval' => 1,
            'starts_on' => '2026-01-01',
            'next_run_on' => '2026-01-01',
            'is_active' => true,
        ]);
        $attributes = [
            'recurring_transaction_id' => $rule->id,
            'scheduled_for' => '2026-01-01',
        ];

        RecurringTransactionRun::query()->create($attributes);

        $this->expectException(UniqueConstraintViolationException::class);
        RecurringTransactionRun::query()->create($attributes);
    }
}
