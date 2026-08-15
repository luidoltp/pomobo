<?php

namespace App\Http\Controllers;

use App\Models\RecurringTransactionRun;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\RecurringTransactionService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

class E2eSupportController extends Controller
{
    public function reset(): JsonResponse
    {
        $this->authorizeHarness();
        Artisan::call('migrate:fresh', ['--force' => true]);
        Setting::query()->whereKey('language')->update(['value' => 'de']);

        User::query()->create([
            'username' => 'admin',
            'display_name' => 'Administrator',
            'email' => null,
            'password' => Hash::make('Admin-passwort-123'),
            'is_admin' => true,
            'is_active' => true,
        ]);

        return response()->json(['reset' => true]);
    }

    public function demo(DemoSeeder $seeder): JsonResponse
    {
        $this->authorizeHarness();
        Artisan::call('migrate:fresh', ['--force' => true]);
        $seeder->run();

        return response()->json([
            'seeded' => true,
            'users' => User::query()->count(),
            'transactions' => Transaction::query()->count(),
        ]);
    }

    public function runRecurring(RecurringTransactionService $service): JsonResponse
    {
        $this->authorizeHarness();
        $today = CarbonImmutable::now(config('pomobo.timezone'))->startOfDay();

        $first = $service->runDue();
        $second = $service->runDue();

        return response()->json([
            'today' => $today->toDateString(),
            'first_run' => $first,
            'second_run' => $second,
            'runs' => RecurringTransactionRun::query()->count(),
            'recurring_transactions' => Transaction::query()->where('source', 'recurring')->count(),
        ]);
    }

    private function authorizeHarness(): void
    {
        abort_unless(app()->environment('testing'), 404);
    }
}
