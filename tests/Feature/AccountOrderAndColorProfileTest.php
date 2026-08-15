<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\ColorProfile;
use App\Models\User;
use App\Services\AccountOrderService;
use App\Services\ColorContrastService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class AccountOrderAndColorProfileTest extends TestCase
{
    use DatabaseMigrations;

    public function test_account_order_is_personal_and_new_access_is_appended(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $john = Account::factory()->create(['name' => 'John']);
        $jane = Account::factory()->create(['name' => 'Jane']);
        $newAccount = Account::factory()->create(['name' => 'Aaron']);

        foreach ([$firstUser, $secondUser] as $user) {
            foreach ([$john, $jane] as $account) {
                AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $user->id, 'access' => 'read']);
            }
        }

        $orders = app(AccountOrderService::class);
        $orders->update($firstUser, [$john->id, $jane->id]);
        $orders->update($secondUser, [$jane->id, $john->id]);

        $this->assertSame(['John', 'Jane'], $orders->accessible($firstUser)->pluck('name')->all());
        $this->assertSame(['Jane', 'John'], $orders->accessible($secondUser)->pluck('name')->all());

        AccountPermission::query()->create(['account_id' => $newAccount->id, 'user_id' => $firstUser->id, 'access' => 'read']);
        $this->assertSame(['John', 'Jane', 'Aaron'], $orders->accessible($firstUser)->pluck('name')->all());

        AccountPermission::query()->where('account_id', $john->id)->where('user_id', $firstUser->id)->delete();
        $this->assertSame(['Jane', 'Aaron'], $orders->accessible($firstUser)->pluck('name')->all());
        $this->assertSame(['Jane', 'John'], $orders->accessible($secondUser)->pluck('name')->all());
    }

    public function test_profile_order_endpoint_ignores_inaccessible_accounts(): void
    {
        $user = User::factory()->create();
        $john = Account::factory()->create(['name' => 'John']);
        $jane = Account::factory()->create(['name' => 'Jane']);
        $hidden = Account::factory()->create(['name' => 'Versteckt']);
        foreach ([$john, $jane] as $account) {
            AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $user->id, 'access' => 'read']);
        }

        $this->actingAs($user)->put(route('profile.account-order.update'), [
            'account_ids' => [$jane->id, $hidden->id, $john->id],
        ])->assertRedirect();

        $this->assertSame(['Jane', 'John'], app(AccountOrderService::class)->accessible($user)->pluck('name')->all());
    }

    public function test_blue_is_protected_default_and_deleted_profiles_fall_back(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $blue = ColorProfile::blue();
        $custom = ColorProfile::query()->create($this->validProfile(['name' => 'Meer', 'slug' => 'meer']));
        $user->update(['color_profile_id' => $custom->id, 'theme' => 'meer']);

        $this->assertSame($blue->id, $admin->color_profile_id);
        foreach (ColorProfile::query()->get() as $profile) {
            $this->assertSame([], app(ColorContrastService::class)->failures($profile->toArray()), $profile->name);
        }
        $this->actingAs($admin)->get(route('admin.color-profiles.edit', $blue))->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.color-profiles.destroy', $blue))->assertForbidden();

        $this->actingAs($admin)->delete(route('admin.color-profiles.destroy', $custom))->assertRedirect(route('admin.settings.edit'));
        $this->assertDatabaseMissing('color_profiles', ['id' => $custom->id]);
        $freshUser = User::query()->findOrFail($user->id);
        $fallback = $freshUser->colorProfile;
        $this->assertInstanceOf(ColorProfile::class, $fallback);
        $this->assertSame('blue', $fallback->slug);
        $this->assertSame('blue', $user->fresh()?->theme);
    }

    public function test_admin_can_create_edit_and_duplicate_accessible_profiles(): void
    {
        $admin = User::factory()->admin()->create();
        $data = $this->validProfile(['name' => 'Meer']);

        $this->actingAs($admin)->post(route('admin.color-profiles.store'), $data)->assertRedirect(route('admin.settings.edit'));
        $profile = ColorProfile::query()->where('name', 'Meer')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.color-profiles.update', $profile), [
            ...$data, 'name' => 'Tiefer Ozean', 'primary_color' => '#164E63',
        ])->assertRedirect(route('admin.settings.edit'));
        $this->assertDatabaseHas('color_profiles', ['id' => $profile->id, 'name' => 'Tiefer Ozean', 'primary_color' => '#164E63']);

        $this->actingAs($admin)->post(route('admin.color-profiles.duplicate', $profile))->assertRedirect();
        $this->assertSame(2, ColorProfile::query()->where('name', 'like', 'Tiefer Ozean%')->count());
    }

    public function test_hex_and_contrast_validation_reject_unsafe_profiles(): void
    {
        $admin = User::factory()->admin()->create();
        $invalidHex = $this->validProfile(['name' => 'Unsicher', 'text_color' => 'red']);
        $this->actingAs($admin)->post(route('admin.color-profiles.store'), $invalidHex)
            ->assertSessionHasErrors('text_color');

        $invalidContrast = $this->validProfile(['name' => 'Zu hell', 'text_color' => '#FFFF00']);
        $this->actingAs($admin)->post(route('admin.color-profiles.store'), $invalidContrast)
            ->assertSessionHasErrors('contrast');

        $this->assertSame([], app(ColorContrastService::class)->failures($this->validProfile()));
    }

    /** @param array<string, string> $overrides
     * @return array<string, mixed>
     */
    private function validProfile(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Testprofil', 'slug' => 'testprofil',
            'primary_color' => '#075985', 'primary_hover_color' => '#0C4A6E',
            'accent_color' => '#B45309', 'background_color' => '#F1F7FB',
            'surface_color' => '#FFFFFF', 'text_color' => '#102A43',
            'border_color' => '#BFD4E1', 'positive_color' => '#287A45',
            'focus_color' => '#9A3412', 'is_system' => false,
        ], $overrides);
    }
}
