<?php

namespace Tests\Unit;

use App\Models\RecurringTransaction;
use App\Services\NextRecurringOccurrenceCalculator;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class NextRecurringOccurrenceCalculatorTest extends TestCase
{
    public function test_weekly_rules_use_selected_weekday_after_today(): void
    {
        $calculator = app(NextRecurringOccurrenceCalculator::class);
        $today = CarbonImmutable::parse('2026-08-09 12:00:00', 'Europe/Vienna');

        $this->assertSame('2026-08-10', $calculator->after($this->rule([
            'weekday' => CarbonImmutable::MONDAY,
        ]), $today)?->toDateString());
        $this->assertSame('2026-08-14', $calculator->after($this->rule([
            'weekday' => CarbonImmutable::FRIDAY,
        ]), $today)?->toDateString());
    }

    public function test_start_dates_in_future_today_and_past_are_handled(): void
    {
        $calculator = app(NextRecurringOccurrenceCalculator::class);
        $today = CarbonImmutable::parse('2026-08-09 12:00:00', 'Europe/Vienna');

        $this->assertSame('2026-09-01', $calculator->after($this->rule([
            'frequency' => 'daily', 'starts_on' => '2026-09-01',
        ]), $today)?->toDateString());
        $this->assertSame('2026-08-10', $calculator->after($this->rule([
            'frequency' => 'daily', 'starts_on' => '2026-08-09',
        ]), $today)?->toDateString());
        $this->assertSame('2026-08-10', $calculator->after($this->rule([
            'frequency' => 'daily', 'starts_on' => '2026-01-01',
        ]), $today)?->toDateString());
    }

    public function test_overdue_interval_inactive_and_end_date_are_respected(): void
    {
        $calculator = app(NextRecurringOccurrenceCalculator::class);
        $today = CarbonImmutable::parse('2026-02-20 12:00:00', 'Europe/Vienna');

        $this->assertSame('2026-03-02', $calculator->after($this->rule([
            'starts_on' => '2026-01-05', 'weekday' => CarbonImmutable::MONDAY, 'interval' => 2,
        ]), $today)?->toDateString());
        $this->assertNull($calculator->after($this->rule(['is_active' => false]), $today));
        $this->assertNull($calculator->after($this->rule(['ends_on' => '2026-02-15']), $today));
    }

    public function test_month_year_and_timezone_boundaries_are_date_safe(): void
    {
        $calculator = app(NextRecurringOccurrenceCalculator::class);

        $this->assertSame('2027-01-01', $calculator->after($this->rule([
            'frequency' => 'daily', 'starts_on' => '2026-12-31',
        ]), CarbonImmutable::parse('2026-12-31 12:00:00', 'Europe/Vienna'))?->toDateString());

        $this->assertSame('2026-03-31', $calculator->after($this->rule([
            'frequency' => 'monthly', 'starts_on' => '2026-01-31', 'month_day' => 31,
        ]), CarbonImmutable::parse('2026-02-28 12:00:00', 'Europe/Vienna'))?->toDateString());

        $this->assertSame('2026-08-17', $calculator->after($this->rule([
            'weekday' => CarbonImmutable::MONDAY,
        ]), CarbonImmutable::parse('2026-08-09 23:30:00', 'UTC'))?->toDateString());
    }

    /** @param array<string, mixed> $overrides */
    private function rule(array $overrides = []): RecurringTransaction
    {
        return new RecurringTransaction(array_merge([
            'type' => 'deposit',
            'amount_minor' => 100,
            'frequency' => 'weekly',
            'interval' => 1,
            'weekday' => CarbonImmutable::MONDAY,
            'month_day' => null,
            'starts_on' => '2026-01-01',
            'ends_on' => null,
            'next_run_on' => '2026-01-01',
            'is_active' => true,
        ], $overrides));
    }
}
