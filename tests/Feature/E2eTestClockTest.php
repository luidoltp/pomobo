<?php

namespace Tests\Feature;

use App\Support\E2eTestClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use LogicException;
use Tests\TestCase;

class E2eTestClockTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        config(['pomobo.e2e_test_now' => null]);
        $this->app['env'] = 'testing';

        parent::tearDown();
    }

    public function test_configured_clock_freezes_backend_time_in_vienna(): void
    {
        config([
            'pomobo.timezone' => 'Europe/Vienna',
            'pomobo.e2e_test_now' => '2026-01-05T12:00:00+01:00',
        ]);

        E2eTestClock::apply($this->app);

        $this->assertSame(
            '2026-01-05T12:00:00+01:00',
            CarbonImmutable::now('Europe/Vienna')->toIso8601String(),
        );
    }

    public function test_absent_clock_configuration_keeps_standard_time_active(): void
    {
        Carbon::setTestNow();
        config(['pomobo.e2e_test_now' => null]);

        E2eTestClock::apply($this->app);

        $this->assertFalse(CarbonImmutable::hasTestNow());
    }

    public function test_configured_clock_is_rejected_outside_testing(): void
    {
        config(['pomobo.e2e_test_now' => '2026-01-05T12:00:00+01:00']);
        $this->app['env'] = 'production';

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('POMOBO_E2E_TEST_NOW may only be used when APP_ENV=testing.');

        E2eTestClock::apply($this->app);
    }
}
