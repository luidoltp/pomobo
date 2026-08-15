<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class LocalizedErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_error_pages_use_the_system_locale(): void
    {
        Setting::query()->whereKey('language')->update(['value' => 'en']);
        $this->registerRoutes();

        $this->get('/_localized-error/403')->assertForbidden()->assertSee('Access denied');
        $this->get('/_localized-error/413')->assertStatus(413)->assertSee('Upload too large');
        $this->get('/_localized-error/419')->assertStatus(419)->assertSee('Session expired');
        $this->get('/_localized-error/500')->assertStatus(500)->assertSee('Unexpected error');
        $this->get('/_localized-error/missing')->assertNotFound()->assertSee('Page not found');
    }

    public function test_authenticated_error_pages_use_the_user_locale(): void
    {
        Setting::query()->whereKey('language')->update(['value' => 'de']);
        $user = User::factory()->create(['locale' => 'en']);
        $this->registerRoutes();
        $this->actingAs($user);

        $this->get('/_localized-error/403')->assertForbidden()->assertSee('Access denied');
        $this->get('/_localized-error/413')->assertStatus(413)->assertSee('Upload too large');
        $this->get('/_localized-error/419')->assertStatus(419)->assertSee('Session expired');
        $this->get('/_localized-error/500')->assertStatus(500)->assertSee('Unexpected error');
        $this->get('/_localized-error/missing')->assertNotFound()->assertSee('Page not found');
    }

    private function registerRoutes(): void
    {
        Route::middleware('web')->group(function (): void {
            Route::get('/_localized-error/403', function (): never {
                abort(403);
            });
            Route::get('/_localized-error/413', function (): never {
                abort(413);
            });
            Route::get('/_localized-error/419', function (): never {
                abort(419);
            });
            Route::get('/_localized-error/500', function (): never {
                throw new RuntimeException('localized-error-test');
            });
        });
    }
}
