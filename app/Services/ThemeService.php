<?php

namespace App\Services;

use App\Models\ColorProfile;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ThemeService
{
    /** @return array{slug:string,name:string,tokens:array<string,string>} */
    public function forUser(?User $user): array
    {
        try {
            if (Schema::hasTable('color_profiles')) {
                $profile = $user?->colorProfile ?: ColorProfile::query()->where('slug', 'blue')->first();
                if ($profile instanceof ColorProfile) {
                    return ['slug' => $profile->slug, 'name' => $profile->name, 'tokens' => $profile->tokens()];
                }
            }
        } catch (Throwable) {
            // Installer and failed-database pages must retain a safe local theme.
        }

        return self::blueFallback();
    }

    /** @return array{slug:string,name:string,tokens:array<string,string>} */
    public static function blueFallback(): array
    {
        return [
            'slug' => 'blue',
            'name' => 'Blau',
            'tokens' => [
                '--color-primary' => '#075985',
                '--color-primary-hover' => '#0C4A6E',
                '--color-accent' => '#B45309',
                '--color-background' => '#F1F7FB',
                '--color-surface' => '#FFFFFF',
                '--color-text' => '#102A43',
                '--color-border' => '#BFD4E1',
                '--color-success' => '#287A45',
                '--color-focus' => '#9A3412',
                '--color-muted' => '#486581',
            ],
        ];
    }

    /** @param array<string, string> $tokens */
    public function inlineStyle(array $tokens): string
    {
        return collect($tokens)
            ->map(fn (string $value, string $name) => $name.':'.$value)
            ->implode(';');
    }
}
