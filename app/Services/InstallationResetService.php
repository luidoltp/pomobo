<?php

namespace App\Services;

use App\Models\ApiIdempotency;
use App\Models\AuditLog;
use App\Models\RecurringTransaction;
use App\Models\RecurringTransactionRun;
use App\Models\Transaction;
use App\Models\TransactionRevision;
use App\Models\User;
use App\Support\InstallationManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class InstallationResetService
{
    public function __construct(
        private readonly RecurringTransactionService $recurring,
        private readonly AuditService $audit,
        private readonly InstallationManager $installation,
    ) {}

    public function deleteTransactions(User $actor): void
    {
        DB::transaction(function () use ($actor): void {
            $count = Transaction::withTrashed()->count();
            ApiIdempotency::query()->whereNotNull('transaction_id')->delete();
            RecurringTransactionRun::query()->delete();
            TransactionRevision::query()->delete();
            Transaction::withTrashed()->update(['reverses_transaction_id' => null]);
            Transaction::withTrashed()->forceDelete();
            AuditLog::query()->where('event', 'like', 'transaction.%')->delete();

            $today = CarbonImmutable::now(config('pomobo.timezone'))->startOfDay();
            foreach (RecurringTransaction::query()->where('is_active', true)->get() as $rule) {
                $next = $rule->next_run_on;
                while ($next->lte($today)) {
                    $next = $this->recurring->nextDate($rule, $next);
                }
                $update = ['next_run_on' => $next];
                if ($rule->ends_on !== null && $next->gt($rule->ends_on)) {
                    $update['is_active'] = false;
                }
                $rule->update($update);
            }

            $this->audit->record('installation.transactions_reset', $actor, null, ['deleted_transactions' => $count]);
        }, attempts: 3);
    }

    public function factoryReset(): void
    {
        if (! config('installation.browser_managed', false)) {
            throw new RuntimeException(__('errors.factory_env'));
        }

        $lock = $this->installation->acquireLock();
        try {
            $driver = DB::connection()->getDriverName();
            if ($driver === 'sqlite') {
                $this->resetSqlite();
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                $this->resetMariaDb();
                $this->installation->resetConfiguration();
            } else {
                throw new RuntimeException(__('errors.factory_driver'));
            }
            $this->clearFileSessions();
        } finally {
            $this->installation->releaseLock($lock);
        }
    }

    private function resetSqlite(): void
    {
        $database = (string) DB::connection()->getConfig('database');
        if ($database === '' || $database === ':memory:' || ! is_file($database)) {
            throw new RuntimeException(__('errors.sqlite_path'));
        }
        $moved = $database.'.factory-reset-'.bin2hex(random_bytes(6));
        DB::disconnect();
        DB::purge();
        if (! @rename($database, $moved)) {
            throw new RuntimeException(__('errors.sqlite_release'));
        }
        try {
            $this->installation->resetConfiguration();
        } catch (Throwable $exception) {
            @rename($moved, $database);
            throw $exception;
        }
        @unlink($moved);
        @unlink($database.'-wal');
        @unlink($database.'-shm');
    }

    private function resetMariaDb(): void
    {
        $pdo = DB::connection()->getPdo();
        $statement = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
        if ($statement === false) {
            throw new RuntimeException(__('errors.database_tables'));
        }
        $tables = $statement->fetchAll(\PDO::FETCH_NUM);
        if (! is_array($tables)) {
            throw new RuntimeException(__('errors.database_tables'));
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tables as $row) {
                $table = '`'.str_replace('`', '``', (string) $row[0]).'`';
                $pdo->exec('DROP TABLE '.$table);
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private function clearFileSessions(): void
    {
        $directory = (string) config('session.files');
        if (! is_dir($directory)) {
            return;
        }
        foreach (scandir($directory) ?: [] as $file) {
            $path = $directory.DIRECTORY_SEPARATOR.$file;
            if ($file !== '.' && $file !== '..' && is_file($path)) {
                @unlink($path);
            }
        }
    }
}
