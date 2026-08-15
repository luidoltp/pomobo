<?php

namespace App\Console\Commands;

use App\Services\RecurringTransactionService;
use App\Services\TransactionLockService;
use Illuminate\Console\Command;

class RunRecurringTransactions extends Command
{
    protected $signature = 'pomobo:run-recurring';

    protected $description = 'Create all due recurring Pomobo transactions';

    public function handle(RecurringTransactionService $service, TransactionLockService $locks): int
    {
        $this->info($service->runDue().' recurring transactions created.');
        $this->info($locks->lockAllDue().' transactions locked.');

        return self::SUCCESS;
    }
}
