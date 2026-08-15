<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_german_and_english_translation_keys_are_identical(): void
    {
        foreach (['ui', 'installer', 'preflight', 'validation', 'auth', 'messages', 'errors', 'pagination', 'passwords', 'iteration'] as $file) {
            $german = require lang_path('de/'.$file.'.php');
            $english = require lang_path('en/'.$file.'.php');
            $this->assertSame($this->keys($german), $this->keys($english), $file.' translation keys differ');
            $this->assertSame([], $this->emptyKeys($german), $file.' contains empty German translations');
            $this->assertSame([], $this->emptyKeys($english), $file.' contains empty English translations');
        }
    }

    public function test_system_locale_is_used_for_guests(): void
    {
        Setting::query()->updateOrCreate(['key' => 'language'], ['value' => 'en']);
        $this->get('/login')->assertOk()->assertSee('Sign in')->assertDontSee('Anmelden');
    }

    public function test_authenticated_user_locale_overrides_system_locale(): void
    {
        Setting::query()->updateOrCreate(['key' => 'language'], ['value' => 'de']);
        $user = User::factory()->create(['locale' => 'en']);
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Hello')->assertSee('Sign out');
        $this->get('/does-not-exist')->assertNotFound()->assertSee('Page not found')->assertDontSee('Seite nicht gefunden');
    }

    public function test_user_can_change_only_to_registered_locale(): void
    {
        $user = User::factory()->create(['locale' => 'de']);
        $this->actingAs($user)->put(route('profile.locale.update'), ['locale' => 'en'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('en', User::query()->findOrFail($user->id)->locale);

        $this->put(route('profile.locale.update'), ['locale' => 'fr'])->assertSessionHasErrors('locale');
        $this->assertSame('en', User::query()->findOrFail($user->id)->locale);
    }

    public function test_logout_returns_to_system_locale_without_leaking_user_locale(): void
    {
        Setting::query()->updateOrCreate(['key' => 'language'], ['value' => 'de']);
        $user = User::factory()->create(['locale' => 'en']);
        $this->actingAs($user)->post('/logout')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Anmelden')->assertDontSee('Sign in');
    }

    public function test_user_without_locale_uses_default_english_system_language(): void
    {
        Setting::query()->updateOrCreate(['key' => 'language'], ['value' => 'en']);
        $user = User::factory()->create(['locale' => null]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Hello')
            ->assertSee('Sign out')
            ->assertDontSee('Hallo');
    }

    public function test_password_number_validation_is_localized_in_both_languages(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['en', 'de'] as $locale) {
            $admin->update(['locale' => $locale]);
            $response = $this->actingAs($admin)->post(route('admin.users.store'), [
                'username' => 'without_number_'.$locale,
                'display_name' => 'Validation '.$locale,
                'password' => 'NoNumbersHere',
                'password_confirmation' => 'NoNumbersHere',
                'is_active' => '1',
            ]);

            $response->assertSessionHasErrors('password');
            $message = session('errors')?->first('password');
            $this->assertIsString($message);
            $this->assertStringNotContainsString('validation.', $message);
            $this->assertSame(__('validation.password.numbers', locale: $locale), $message);
        }
    }

    public function test_important_authenticated_pages_do_not_render_translation_keys(): void
    {
        $admin = User::factory()->admin()->create();
        $account = Account::factory()->create();

        foreach (['en', 'de'] as $locale) {
            $admin->update(['locale' => $locale]);
            foreach ([
                route('dashboard'),
                route('profile.edit'),
                route('accounts.show', $account),
                route('transactions.create', $account),
                route('transactions.recent'),
                route('admin.recurring.index'),
                route('admin.users.index'),
                route('admin.settings.edit'),
                route('about'),
                route('admin.update.show'),
            ] as $url) {
                $content = $this->actingAs($admin)->get($url)->assertOk()->getContent();
                $this->assertIsString($content);
                $this->assertDoesNotMatchRegularExpression(
                    '/>(?:validation|messages|ui|iteration)\.[a-z0-9_.-]+</i',
                    $content,
                    $locale.' rendered a translation key at '.$url,
                );
            }
        }
    }

    /**
     * @param  array<string|int, mixed>  $values
     * @return list<string>
     */
    private function keys(array $values, string $prefix = ''): array
    {
        $keys = [];
        foreach ($values as $key => $value) {
            $path = $prefix.(string) $key;
            $keys[] = $path;
            if (is_array($value)) {
                array_push($keys, ...$this->keys($value, $path.'.'));
            }
        }
        sort($keys);

        return $keys;
    }

    /**
     * @param  array<string|int, mixed>  $values
     * @return list<string>
     */
    private function emptyKeys(array $values, string $prefix = ''): array
    {
        $keys = [];
        foreach ($values as $key => $value) {
            $path = $prefix.(string) $key;
            if (is_array($value)) {
                array_push($keys, ...$this->emptyKeys($value, $path.'.'));
            } elseif (! is_string($value) || trim($value) === '') {
                $keys[] = $path;
            }
        }
        sort($keys);

        return $keys;
    }
}
