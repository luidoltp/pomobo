<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AccountAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_accounts_without_permission_are_hidden_and_forbidden(): void
    {
        $user = User::factory()->create();
        $visible = Account::factory()->create(['name' => 'Anna']);
        $hidden = Account::factory()->create(['name' => 'Geheim']);
        AccountPermission::query()->create([
            'account_id' => $visible->id,
            'user_id' => $user->id,
            'access' => 'read',
        ]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Anna')
            ->assertDontSee('Geheim');

        $this->actingAs($user)->get(route('accounts.show', $hidden))->assertForbidden();
    }

    public function test_read_and_write_permissions_are_enforced_by_policy(): void
    {
        $reader = User::factory()->create();
        $writer = User::factory()->create();
        $account = Account::factory()->create();

        AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $reader->id, 'access' => 'read']);
        AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $writer->id, 'access' => 'write']);

        $this->assertTrue(Gate::forUser($reader)->allows('view', $account));
        $this->assertFalse(Gate::forUser($reader)->allows('transact', $account));
        $this->assertTrue(Gate::forUser($writer)->allows('view', $account));
        $this->assertTrue(Gate::forUser($writer)->allows('transact', $account));
    }

    public function test_archived_account_cannot_be_written_by_normal_user(): void
    {
        $writer = User::factory()->create();
        $account = Account::factory()->archived()->create();
        AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $writer->id, 'access' => 'write']);

        $this->assertTrue(Gate::forUser($writer)->allows('view', $account));
        $this->assertFalse(Gate::forUser($writer)->allows('transact', $account));
    }

    public function test_administrator_manages_accounts_and_permissions(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.accounts.store'), [
            'name' => 'Taschengeld Anna',
            'description' => 'Virtuelles Konto',
            'currency' => 'EUR',
        ])->assertRedirect();

        $account = Account::query()->firstOrFail();

        $this->actingAs($admin)->put(route('admin.accounts.permissions.update', $account), [
            'permissions' => [$user->id => 'write'],
        ])->assertRedirect();

        $this->assertDatabaseHas('account_permissions', [
            'account_id' => $account->id,
            'user_id' => $user->id,
            'access' => 'write',
        ]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'account.created']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'account.permissions_updated']);
    }
}
