<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class ApplySettings
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('installation.installed', false)) {
            return $next($request);
        }

        if (Schema::hasTable('settings')) {
            $settings = Setting::query()->pluck('value', 'key');
            foreach ($settings as $key => $value) {
                if ($key === 'web_cron_key') {
                    continue;
                }

                config()->set('pomobo.'.$key, $value);
            }
            app()->setLocale((string) ($settings['language'] ?? config('app.locale')));
            date_default_timezone_set((string) ($settings['timezone'] ?? config('app.timezone')));
        }

        return $next($request);
    }
}
