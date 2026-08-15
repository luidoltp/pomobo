<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;

class LocalizedFormatter
{
    public function date(DateTimeInterface $value): string
    {
        return $this->carbon($value)->locale(app()->getLocale())->isoFormat('L');
    }

    public function dateTime(DateTimeInterface $value): string
    {
        return $this->carbon($value)->locale(app()->getLocale())->isoFormat('L LT');
    }

    private function carbon(DateTimeInterface $value): CarbonInterface
    {
        /** @var CarbonInterface $localized */
        $localized = $value instanceof CarbonInterface
            ? $value->copy()
            : CarbonImmutable::instance($value);

        return $localized->setTimezone(config('pomobo.timezone'));
    }
}
