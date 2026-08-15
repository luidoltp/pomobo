<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'display_name',
        'email',
        'password',
        'is_admin',
        'is_active',
        'last_login_at',
        'theme',
        'color_profile_id',
        'locale',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if ($user->color_profile_id !== null || ! Schema::hasTable('color_profiles')) {
                return;
            }

            $requested = $user->theme ?: 'blue';
            $profile = ColorProfile::query()->where('slug', $requested)->first()
                ?? ColorProfile::query()->where('slug', 'blue')->first();
            if (! $profile instanceof ColorProfile) {
                return;
            }

            $user->color_profile_id = $profile->getKey();
            $user->theme = $profile->slug;
        });
    }

    /**
     * @return HasMany<DeviceToken, $this>
     */
    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /** @return BelongsToMany<Account, $this> */
    public function accounts(): BelongsToMany
    {
        return $this->belongsToMany(Account::class, 'account_permissions')
            ->withPivot('access')
            ->withTimestamps();
    }

    /** @return BelongsTo<ColorProfile, $this> */
    public function colorProfile(): BelongsTo
    {
        return $this->belongsTo(ColorProfile::class);
    }

    /** @return HasMany<UserAccountPreference, $this> */
    public function accountPreferences(): HasMany
    {
        return $this->hasMany(UserAccountPreference::class);
    }
}
