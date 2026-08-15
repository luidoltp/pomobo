<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_can_create_a_user(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'username' => 'anna',
            'display_name' => 'Anna',
            'email' => null,
            'password' => 'Abcdef12',
            'password_confirmation' => 'Abcdef12',
            'is_active' => '1',
            'is_admin' => '0',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'username' => 'anna',
            'display_name' => 'Anna',
            'is_active' => true,
            'is_admin' => false,
        ]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.created']);
    }

    public function test_a_normal_user_cannot_access_user_administration(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.users.index'))
            ->assertForbidden();
    }

    public function test_an_administrator_cannot_demote_or_deactivate_themselves(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'username' => $admin->username,
            'display_name' => $admin->display_name,
            'email' => $admin->email,
            'password' => '',
            'password_confirmation' => '',
            'is_active' => '0',
            'is_admin' => '0',
        ])->assertSessionHasErrors('is_admin');

        $admin->refresh();
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->is_admin);
    }

    public function test_passwords_are_never_stored_in_audit_metadata(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'username' => $user->username,
            'display_name' => $user->display_name,
            'email' => $user->email,
            'password' => 'neues-passwort-123',
            'password_confirmation' => 'neues-passwort-123',
            'is_active' => '1',
            'is_admin' => '0',
        ])->assertRedirect();

        $serializedAudit = json_encode(
            DB::table('audit_logs')->get()->all(), JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('neues-passwort-123', $serializedAudit);
    }

    public function test_security_headers_are_present(): void
    {
        $this->get(route('login'))
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'same-origin');
    }
}
