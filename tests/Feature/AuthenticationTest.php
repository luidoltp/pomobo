<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_active_user_can_log_in_with_username_and_password(): void
    {
        $user = User::factory()->create([
            'username' => 'anna',
            'password' => Hash::make('sicheres-passwort-123'),
        ]);

        $response = $this->post(route('login.store'), [
            'username' => 'ANNA',
            'password' => 'sicheres-passwort-123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $freshUser = $user->fresh();

        $this->assertInstanceOf(User::class, $freshUser);
        $this->assertNotNull($freshUser->last_login_at);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.login_succeeded',
            'actor_user_id' => $user->getKey(),
        ]);
    }

    public function test_a_wrong_password_is_rejected_and_audited_without_password(): void
    {
        $user = User::factory()->create(['username' => 'anna']);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'username' => 'anna',
            'password' => 'falsch',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('username');
        $this->assertGuest();

        $log = AuditLog::query()->where('event', 'auth.login_failed')->firstOrFail();
        $this->assertSame($user->getKey(), $log->actor_user_id);
        $this->assertStringNotContainsString('falsch', json_encode($log->metadata, JSON_THROW_ON_ERROR));
    }

    public function test_an_inactive_user_cannot_log_in(): void
    {
        User::factory()->inactive()->create([
            'username' => 'anna',
            'password' => Hash::make('sicheres-passwort-123'),
        ]);

        $this->post(route('login.store'), [
            'username' => 'anna',
            'password' => 'sicheres-passwort-123',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_logout_invalidates_the_session_and_is_audited(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.logout',
            'actor_user_id' => $user->getKey(),
        ]);
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['username' => 'anna']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login.store'), [
                'username' => 'anna',
                'password' => 'falsch',
            ])->assertSessionHasErrors('username');
        }

        $this->post(route('login.store'), [
            'username' => 'anna',
            'password' => 'falsch',
        ])->assertTooManyRequests();
    }
}
