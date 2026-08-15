<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\User;
use App\Services\DeviceTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_persistent_token_is_hashed_and_rotated(): void
    {
        $user = User::factory()->create();
        $service = app(DeviceTokenService::class);

        $cookie = $service->issue($user, 'Test Browser');
        $stored = DeviceToken::query()->firstOrFail();
        $oldHash = $stored->token_hash;

        $cookieValue = $cookie->getValue();

        $this->assertNotNull($cookieValue);
        $this->assertStringNotContainsString($cookieValue, $oldHash);

        $authentication = $service->authenticate($cookieValue, 'Test Browser');

        $this->assertNotNull($authentication);
        $this->assertTrue($authentication->user->is($user));
        $this->assertNotSame($cookieValue, $authentication->rotatedCookie->getValue());
        $freshToken = $stored->fresh();

        $this->assertInstanceOf(DeviceToken::class, $freshToken);
        $this->assertNotSame($oldHash, $freshToken->token_hash);
    }

    public function test_persistent_cookie_uses_production_security_attributes(): void
    {
        config(['session.secure' => true]);
        $user = User::factory()->create();

        $cookie = app(DeviceTokenService::class)->issue($user);

        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    public function test_an_invalid_device_token_is_rejected(): void
    {
        $this->assertNull(app(DeviceTokenService::class)->authenticate('invalid.token'));
    }

    public function test_a_device_cookie_restores_an_authenticated_session(): void
    {
        $user = User::factory()->create();
        $cookie = app(DeviceTokenService::class)->issue($user);

        $cookieValue = $cookie->getValue();

        $this->assertNotNull($cookieValue);
        $this->withCookie(DeviceTokenService::COOKIE_NAME, $cookieValue)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee($user->display_name);

        $this->assertAuthenticatedAs($user);
    }

    public function test_password_change_revokes_all_device_tokens(): void
    {
        $user = User::factory()->create();
        app(DeviceTokenService::class)->issue($user);

        $this->actingAs($user)->put(route('profile.password.update'), [
            'current_password' => 'password-for-tests',
            'password' => 'neues-passwort-123',
            'password_confirmation' => 'neues-passwort-123',
        ])->assertRedirect();

        $this->assertNotNull(DeviceToken::query()->firstOrFail()->revoked_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.password_changed']);
    }

    public function test_admin_deactivation_revokes_all_device_tokens(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        app(DeviceTokenService::class)->issue($user);

        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'username' => $user->username,
            'display_name' => $user->display_name,
            'email' => $user->email,
            'password' => '',
            'password_confirmation' => '',
            'is_active' => '0',
            'is_admin' => '0',
        ])->assertRedirect(route('admin.users.index'));

        $freshUser = $user->fresh();

        $this->assertInstanceOf(User::class, $freshUser);
        $this->assertFalse($freshUser->is_active);
        $this->assertNotNull(DeviceToken::query()->firstOrFail()->revoked_at);
    }
}
