<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Carbon;
use LogicException;

final class E2eTestClock
{
    public static function apply(Application $application): void
    {
        $configuredNow = config('pomobo.e2e_test_now');

        if (! self::isConfigured()) {
            return;
        }

        if (! $application->environment('testing')) {
            throw new LogicException('POMOBO_E2E_TEST_NOW may only be used when APP_ENV=testing.');
        }

        $timezone = (string) config('pomobo.timezone', 'Europe/Vienna');
        $testNow = CarbonImmutable::parse((string) $configuredNow, $timezone)->setTimezone($timezone);

        Carbon::setTestNow($testNow);
    }

    public static function isConfigured(): bool
    {
        $configuredNow = config('pomobo.e2e_test_now');

        return is_string($configuredNow) && trim($configuredNow) !== '';
    }
}
