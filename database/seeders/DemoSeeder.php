<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\ColorProfile;
use App\Models\RecurringTransaction;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionLockService;
use App\Services\TransactionRevisionService;
use App\Services\TransactionService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo data may only be created in local or testing environments.');
        }

        Setting::query()->updateOrCreate(['key' => 'application_name'], ['value' => 'Pomobo Demo']);
        Setting::query()->updateOrCreate(['key' => 'language'], ['value' => 'de']);

        $admin = $this->user('admin', 'Administrator', $this->password('POMOBO_DEMO_ADMIN_PASSWORD', 'Pomobo-Demo-Admin-2026'), true, 'blue');
        $writer = $this->user('john', 'John', $this->password('POMOBO_DEMO_WRITER_PASSWORD', 'Pomobo-Demo-Write-2026'), false, 'pomobo-turquoise');
        $reader = $this->user('jane', 'Jane', $this->password('POMOBO_DEMO_READER_PASSWORD', 'Pomobo-Demo-Read-2026'), false, 'purple');

        $pocketMoney = Account::query()->updateOrCreate(
            ['name' => 'John'],
            [
                'description' => 'Personal demo pocket-money account',
                'currency' => 'EUR',
                'is_archived' => false,
                'transaction_lock_after_days' => 7,
            ],
        );
        $family = Account::query()->updateOrCreate(
            ['name' => 'Jane'],
            [
                'description' => 'Second personal demo account',
                'currency' => 'EUR',
                'is_archived' => false,
                'transaction_lock_after_days' => 14,
            ],
        );
        $activity = Account::query()->updateOrCreate(
            ['name' => 'Shared activities'],
            [
                'description' => 'Activity-rich account for recent transactions and lock states',
                'currency' => 'EUR',
                'is_archived' => false,
                'transaction_lock_after_days' => null,
            ],
        );

        $this->permission($pocketMoney, $writer, 'write');
        $this->permission($pocketMoney, $reader, 'read');
        $this->permission($family, $writer, 'write');
        $this->permission($family, $reader, 'read');
        $this->permission($activity, $writer, 'write');

        $transactions = app(TransactionService::class);
        $revisions = app(TransactionRevisionService::class);
        $locks = app(TransactionLockService::class);
        $demoNow = CarbonImmutable::now(config('pomobo.timezone'));

        $this->bookOnce($transactions, $pocketMoney, 'deposit', 2000, 'Geburtstagsgeld', $writer, 'demo-birthday', $demoNow->subDays(8));
        $this->bookOnce($transactions, $pocketMoney, 'withdrawal', 450, 'Eis', $writer, 'demo-ice-cream', $demoNow->subDays(5));
        $this->bookOnce($transactions, $pocketMoney, 'deposit', 500, 'Taschengeld', $writer, 'demo-pocket-money', $demoNow->subDays(2));
        $this->bookOnce($transactions, $family, 'deposit', 3000, 'Familienbudget', $admin, 'demo-family-budget', $demoNow->subDays(6));
        $this->bookOnce($transactions, $family, 'withdrawal', 1200, 'Zoo', $writer, 'demo-zoo', $demoNow->subDays(1));

        $this->bookOnce(
            $transactions,
            $pocketMoney,
            'withdrawal',
            3500,
            'Automatically locked expense',
            $writer,
            'demo-auto-locked',
            $demoNow->subDays(20),
        );

        $this->bookOnce(
            $transactions,
            $family,
            'withdrawal',
            700,
            'Older automatically locked expense',
            $writer,
            'demo-jane-auto-locked',
            $demoNow->subDays(20),
        );

        $correctedOpen = $this->bookOnce(
            $transactions,
            $family,
            'deposit',
            250,
            'Young corrected transaction',
            $writer,
            'demo-corrected-open',
            $demoNow->subDays(5),
        );
        if ($correctedOpen->revision_count === 0) {
            $revisions->correct($correctedOpen, $writer, 400, 'Young correction remains open', 0);
        }

        $correctedThenLocked = $this->bookOnce(
            $transactions,
            $pocketMoney,
            'withdrawal',
            700,
            'Correction before automatic deadline',
            $writer,
            'demo-corrected-then-locked',
            $demoNow->subDays(12),
        );
        if ($correctedThenLocked->revision_count === 0) {
            $originalTestNow = CarbonImmutable::getTestNow();
            CarbonImmutable::setTestNow($demoNow->subDays(8));
            try {
                $revisions->correct($correctedThenLocked, $writer, 900, 'Corrected before deadline, locked later', 0);
            } finally {
                CarbonImmutable::setTestNow($originalTestNow);
            }
        }

        $manuallyLocked = $this->bookOnce(
            $transactions,
            $activity,
            'deposit',
            500,
            'Manual lock example',
            null,
            'demo-manual-locked',
            $demoNow->subDays(2),
            'recurring',
        );
        $adminUnlocked = $this->bookOnce(
            $transactions,
            $activity,
            'deposit',
            400,
            'Correction before unlock',
            $writer,
            'demo-admin-unlocked',
            $demoNow->subDays(12),
        );
        if ($adminUnlocked->revision_count === 0) {
            $adminUnlocked = $revisions->correct($adminUnlocked, $writer, 650, 'Corrected demo booking', 0);
        }

        $deleted = $this->bookOnce(
            $transactions,
            $activity,
            'withdrawal',
            300,
            'Deleted demo booking',
            $writer,
            'demo-deleted',
            $demoNow->subDays(4),
        );
        if (! $deleted->is_effectively_deleted) {
            $revisions->delete($deleted, $writer, $deleted->lock_version, 'Demo deletion');
        }

        $this->bookOnce(
            $transactions,
            $activity,
            'withdrawal',
            1250,
            'Direct delete test',
            $writer,
            'demo-direct-delete-test',
            $demoNow->subHours(3),
        );

        foreach (range(0, 29) as $day) {
            $number = $day + 1;
            $occurredAt = $day === 0
                ? $demoNow
                : $demoNow->startOfDay()->subDays($day)->addHours(12);
            $this->bookOnce(
                $transactions,
                $activity,
                $number % 3 === 0 ? 'deposit' : 'withdrawal',
                75 + (($number % 6) * 25),
                'Recent demo entry '.$number,
                $writer,
                'demo-recent-'.$number,
                $occurredAt,
            );
        }

        $locks->lockAllDue();
        $locks->lockManually($manuallyLocked->fresh() ?? $manuallyLocked, $admin, 'Demo manual lock');
        $locks->unlockManually($adminUnlocked->fresh() ?? $adminUnlocked, $admin, 'Demo persistent unlock');

        $nextMonday = CarbonImmutable::now(config('pomobo.timezone'))->startOfDay()->next(CarbonImmutable::MONDAY);
        RecurringTransaction::query()->updateOrCreate(
            ['account_id' => $pocketMoney->id, 'note' => 'Wöchentliches Taschengeld'],
            [
                'type' => 'deposit',
                'amount_minor' => 500,
                'frequency' => 'weekly',
                'interval' => 1,
                'weekday' => 1,
                'month_day' => null,
                'starts_on' => $nextMonday,
                'ends_on' => null,
                'next_run_on' => $nextMonday,
                'is_active' => true,
            ],
        );
    }

    private function password(string $variable, string $testingPassword): string
    {
        if (app()->environment('testing')) {
            return $testingPassword;
        }

        $password = config('pomobo.demo_passwords.'.$variable);
        if (! is_string($password) || trim($password) === '') {
            throw new RuntimeException($variable.' must be provided for local demo seeding.');
        }

        return $password;
    }

    private function user(string $username, string $displayName, string $password, bool $admin = false, string $theme = 'blue'): User
    {
        $profile = ColorProfile::query()->where('slug', $theme)->firstOrFail();

        return User::query()->updateOrCreate(
            ['username' => $username],
            [
                'display_name' => $displayName,
                'email' => null,
                'password' => Hash::make($password),
                'is_admin' => $admin,
                'is_active' => true,
                'theme' => $theme,
                'color_profile_id' => $profile->getKey(),
                'locale' => 'de',
            ],
        );
    }

    private function permission(Account $account, User $user, string $access): void
    {
        AccountPermission::query()->updateOrCreate(
            ['account_id' => $account->id, 'user_id' => $user->id],
            ['access' => $access],
        );
    }

    private function bookOnce(
        TransactionService $transactions,
        Account $account,
        string $type,
        int $amountMinor,
        string $note,
        ?User $actor,
        string $reference,
        CarbonInterface $occurredAt,
        string $source = 'demo',
    ): Transaction {
        $existing = Transaction::query()
            ->where('account_id', $account->id)
            ->where('external_reference', $reference)
            ->first();
        if ($existing instanceof Transaction) {
            return $existing;
        }

        $transaction = $transactions->book(
            $account,
            $type,
            $amountMinor,
            $note,
            $actor,
            $source,
            $occurredAt,
            $reference,
        );
        $transaction->offsetUnset('balance_minor');
        $transaction->forceFill(['created_at' => $occurredAt, 'updated_at' => $occurredAt])->save();

        return $transaction->fresh() ?? $transaction;
    }
}
