<?php

namespace App\Services;

use InvalidArgumentException;

class MoneyParser
{
    public function parseToMinor(string $value): int
    {
        $normalized = str_replace([' ', ','], ['', '.'], trim($value));

        if (! preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/', $normalized)) {
            throw new InvalidArgumentException('Invalid monetary amount.');
        }

        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');
        $minor = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');

        if ($minor <= 0) {
            throw new InvalidArgumentException('Amount must be positive.');
        }

        return $minor;
    }

    public function format(int $minor, string $currency = 'EUR'): string
    {
        $negative = $minor < 0;
        $absolute = abs($minor);
        $english = app()->getLocale() === 'en';
        $whole = number_format(intdiv($absolute, 100), 0, $english ? '.' : ',', $english ? ',' : '.');
        $number = $whole.($english ? '.' : ',').str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);

        if ($currency === 'EUR') {
            return ($negative ? '-' : '').'€'.($english ? '' : ' ').$number;
        }

        return ($negative ? '-' : '').$currency.' '.$number;
    }

    public function input(int $minor): string
    {
        return number_format($minor / 100, 2, app()->getLocale() === 'en' ? '.' : ',', '');
    }

    public function signed(int $minor, string $type, string $currency = 'EUR'): string
    {
        return $this->format($type === 'withdrawal' ? -$minor : $minor, $currency);
    }
}
