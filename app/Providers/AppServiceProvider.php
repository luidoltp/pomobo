<?php

namespace App\Providers;

use App\Models\ApiToken;
use App\Services\ReleaseVersion;
use App\Support\E2eTestClock;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(ReleaseVersion $releaseVersion): void
    {
        config(['pomobo.version' => $releaseVersion->version()]);
        E2eTestClock::apply($this->app);

        RateLimiter::for('login', function (Request $request): Limit {
            $username = Str::lower((string) $request->input('username'));

            return Limit::perMinute(5)->by($username.'|'.$request->ip());
        });

        RateLimiter::for('api-token', function (Request $request): Limit {
            $token = $request->attributes->get('api_token');
            $key = $token instanceof ApiToken ? (string) $token->getKey() : $request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('installer', function (Request $request): Limit {
            return Limit::perMinute(30)->by($request->ip());
        });
    }
}
