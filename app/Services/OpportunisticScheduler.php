<?php

namespace App\Services;

use Throwable;

class OpportunisticScheduler
{
    public function __construct(
        private readonly RecurringTransactionService $recurring,
        private readonly TransactionLockService $locks,
    ) {}

    public function runIfDue(): bool
    {
        $stateDirectory = (string) config('pomobo.scheduler_state_path', storage_path('framework/cache'));
        $marker = $stateDirectory.DIRECTORY_SEPARATOR.'pomobo-recurring-check.timestamp';
        $lockPath = $stateDirectory.DIRECTORY_SEPARATOR.'pomobo-recurring-check.lock';
        $now = time();

        clearstatcache(true, $marker);
        $lastCheck = @filemtime($marker);

        if (is_int($lastCheck) && $lastCheck > $now - 60) {
            return false;
        }

        if (! is_dir($stateDirectory) || ! is_writable($stateDirectory)) {
            return false;
        }

        $lock = @fopen($lockPath, 'c+b');

        if (! is_resource($lock) || ! flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }

            return false;
        }

        try {
            clearstatcache(true, $marker);
            $lastCheck = @filemtime($marker);

            if (is_int($lastCheck) && $lastCheck > time() - 60) {
                return false;
            }

            if (! @touch($marker, $now)) {
                return false;
            }

            $this->recurring->runDue();
            $this->locks->lockAllDue();

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
