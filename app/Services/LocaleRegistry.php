<?php

namespace App\Services;

class LocaleRegistry
{
    /** @return array<string, string> */
    public function all(): array
    {
        /** @var array<string, string> $locales */
        $locales = config('pomobo.locales', ['en' => 'English', 'de' => 'Deutsch']);

        return $locales;
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_keys($this->all());
    }

    public function supports(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, $this->all());
    }

    public function resolve(?string $locale, string $fallback = 'en'): string
    {
        if ($this->supports($locale)) {
            return (string) $locale;
        }

        return $this->supports($fallback) ? $fallback : 'en';
    }
}
