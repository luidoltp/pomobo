<?php

namespace Tests\Unit;

use App\Services\LocalizedFormatter;
use App\Services\MoneyParser;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class LocalizedFormattingTest extends TestCase
{
    public function test_german_and_english_money_formats_keep_integer_minor_units(): void
    {
        app()->setLocale('de');
        $this->assertSame('€ 1.234,56', app(MoneyParser::class)->format(123456));
        $this->assertSame('-€ 2,99', app(MoneyParser::class)->format(-299));

        app()->setLocale('en');
        $this->assertSame('€1,234.56', app(MoneyParser::class)->format(123456));
        $this->assertSame('-€2.99', app(MoneyParser::class)->format(-299));
    }

    public function test_dates_follow_active_locale_and_application_timezone(): void
    {
        config(['pomobo.timezone' => 'Europe/Vienna']);
        $date = CarbonImmutable::parse('2026-12-31T23:30:00Z');
        app()->setLocale('de');
        $this->assertSame('01.01.2027 00:30', app(LocalizedFormatter::class)->dateTime($date));
        app()->setLocale('en');
        $this->assertSame('01/01/2027 12:30 AM', app(LocalizedFormatter::class)->dateTime($date));
    }
}
