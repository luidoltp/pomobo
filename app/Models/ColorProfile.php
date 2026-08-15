<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ColorProfile extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'slug', 'name', 'primary_color', 'primary_hover_color', 'accent_color',
        'background_color', 'surface_color', 'text_color', 'border_color',
        'positive_color', 'focus_color',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return array<string, string> */
    public function tokens(): array
    {
        return [
            '--color-primary' => $this->primary_color,
            '--color-primary-hover' => $this->primary_hover_color,
            '--color-accent' => $this->accent_color,
            '--color-background' => $this->background_color,
            '--color-surface' => $this->surface_color,
            '--color-text' => $this->text_color,
            '--color-border' => $this->border_color,
            '--color-success' => $this->positive_color,
            '--color-focus' => $this->focus_color,
            '--color-muted' => $this->text_color,
        ];
    }

    public static function blue(): self
    {
        return self::query()->where('slug', 'blue')->firstOrFail();
    }
}
