<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\Setting;
use App\Models\User;
use App\Services\TransactionRevisionService;
use App\Services\TransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecentTransactionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_user_sees_chronological_activity_only_for_readable_accounts(): void
    {
        $user = User::factory()->create(['display_name' => 'John', 'locale' => 'en']);
        $accountA = Account::factory()->create(['name' => 'Account A']);
        $accountB = Account::factory()->create(['name' => 'Account B']);
        $hidden = Account::factory()->create(['name' => 'Secret C']);
        $this->grant($accountA, $user, 'write');
        $this->grant($accountB, $user, 'read');

        CarbonImmutable::setTestNow('2026-08-01 09:00:00');
        $old = app(TransactionService::class)->book($accountA, 'deposit', 1000, 'Old transaction', $user, 'web');
        CarbonImmutable::setTestNow('2026-08-02 09:00:00');
        app(TransactionService::class)->book($accountB, 'withdrawal', 200, 'Automatic event', null, 'recurring');
        CarbonImmutable::setTestNow('2026-08-03 09:00:00');
        app(TransactionService::class)->book($hidden, 'deposit', 9999, 'Hidden event', $user, 'web');
        CarbonImmutable::setTestNow('2026-08-10 09:00:00');
        app(TransactionRevisionService::class)->correct($old, $user, 900, 'Newest correction', 0);

        $this->actingAs($user)->get(route('transactions.recent'))
            ->assertOk()
            ->assertSeeInOrder(['Newest correction', 'Automatic event', 'Old transaction'])
            ->assertSee('Correction')
            ->assertSee('Automatic transaction')
            ->assertDontSee('Hidden event')
            ->assertDontSee('Secret C');
    }

    public function test_deletion_is_visible_but_admin_direct_edit_is_not_a_new_event(): void
    {
        $admin = User::factory()->admin()->create(['locale' => 'en']);
        $writer = User::factory()->create(['display_name' => 'Jane', 'locale' => 'en']);
        $account = Account::factory()->create(['name' => 'Activity']);
        $this->grant($account, $writer, 'write');

        CarbonImmutable::setTestNow('2026-08-01 09:00:00');
        $deleted = app(TransactionService::class)->book($account, 'withdrawal', 300, 'To delete', $writer, 'web');
        $direct = app(TransactionService::class)->book($account, 'deposit', 500, 'Direct original', $writer, 'web');
        CarbonImmutable::setTestNow('2026-08-05 09:00:00');
        app(TransactionRevisionService::class)->delete($deleted, $writer, 0);
        CarbonImmutable::setTestNow('2026-08-10 09:00:00');
        app(TransactionService::class)->directEdit($direct, $admin, 700, 'Admin-only edit', 'Correction', 0);

        $response = $this->actingAs($writer)->get(route('transactions.recent'));
        $response->assertOk()
            ->assertSee('Deletion')
            ->assertSee('To delete')
            ->assertSee('Admin-only edit')
            ->assertDontSee('Direct original');

        $html = $response->getContent();
        $this->assertIsString($html);
        $this->assertLessThan(strpos($html, 'Admin-only edit'), strpos($html, 'To delete'));
    }

    public function test_recent_activity_is_paginated_and_localized(): void
    {
        Setting::query()->whereKey('transactions_per_page')->update(['value' => '2']);
        $user = User::factory()->create(['locale' => 'de']);
        $account = Account::factory()->create();
        $this->grant($account, $user, 'write');

        foreach (range(1, 3) as $day) {
            CarbonImmutable::setTestNow("2026-08-0{$day} 09:00:00");
            app(TransactionService::class)->book($account, 'deposit', $day * 100, 'Eintrag '.$day, $user, 'web');
        }

        $this->actingAs($user)->get(route('transactions.recent'))
            ->assertOk()
            ->assertSee('Letzte Buchungen')
            ->assertSee('Eintrag 3')
            ->assertSee('Eintrag 2')
            ->assertDontSee('Eintrag 1')
            ->assertSee('?page=2', false);

        $user->update(['locale' => 'en']);
        $this->actingAs($user)->get(route('transactions.recent'))
            ->assertOk()
            ->assertSee('Recent transactions')
            ->assertDontSee('Letzte Buchungen');
    }

    private function grant(Account $account, User $user, string $access): void
    {
        AccountPermission::query()->create([
            'account_id' => $account->id,
            'user_id' => $user->id,
            'access' => $access,
        ]);
    }
}
