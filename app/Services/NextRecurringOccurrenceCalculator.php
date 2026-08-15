<?php

namespace App\Services;

use App\Models\RecurringTransaction;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class NextRecurringOccurrenceCalculator
{
    public function first(RecurringTransaction $rule): CarbonImmutable
    {
        $start = CarbonImmutable::parse($rule->starts_on, config('pomobo.timezone'))->startOfDay();

        return match ($rule->frequency) {
            'daily' => $start,
            'weekly' => $this->firstWeekly($start, $rule->weekday),
            'monthly' => $this->firstMonthly($start, $rule->month_day, $rule->interval),
            default => throw new InvalidArgumentException('Unsupported recurring frequency.'),
        };
    }

    public function after(RecurringTransaction $rule, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        if (! $rule->is_active) {
            return null;
        }

        $today = ($now ?? CarbonImmutable::now(config('pomobo.timezone')))
            ->setTimezone(config('pomobo.timezone'))
            ->startOfDay();
        $candidate = $this->first($rule);

        while ($candidate->lte($today)) {
            $candidate = $this->next($rule, $candidate);
        }

        if ($rule->ends_on !== null && $candidate->gt($rule->ends_on)) {
            return null;
        }

        return $candidate;
    }

    public function next(RecurringTransaction $rule, CarbonImmutable $from): CarbonImmutable
    {
        return match ($rule->frequency) {
            'daily' => $from->addDays($rule->interval),
            'weekly' => $from->addWeeks($rule->interval),
            'monthly' => $this->nextMonthly($from, $rule->month_day, $rule->interval),
            default => throw new InvalidArgumentException('Unsupported recurring frequency.'),
        };
    }

    private function firstWeekly(CarbonImmutable $start, ?int $weekday): CarbonImmutable
    {
        $target = $weekday ?? $start->isoWeekday();
        $offset = ($target - $start->isoWeekday() + 7) % 7;

        return $start->addDays($offset);
    }

    private function firstMonthly(CarbonImmutable $start, ?int $monthDay, int $interval): CarbonImmutable
    {
        $day = $monthDay ?? $start->day;
        $candidate = $start->day(min($day, $start->daysInMonth));

        if ($candidate->lt($start)) {
            return $this->nextMonthly($candidate, $day, $interval);
        }

        return $candidate;
    }

    private function nextMonthly(CarbonImmutable $from, ?int $monthDay, int $interval): CarbonImmutable
    {
        $targetMonth = $from->startOfMonth()->addMonthsNoOverflow($interval);

        return $targetMonth->day(min($monthDay ?? $from->day, $targetMonth->daysInMonth));
    }
}
