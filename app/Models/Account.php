<?php

namespace App\Models;

use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'description', 'currency', 'is_archived', 'transaction_lock_after_days',
    ];

    protected function casts(): array
    {
        return [
            'is_archived' => 'boolean',
            'transaction_lock_after_days' => 'integer',
        ];
    }

    /** @return HasMany<AccountPermission, $this> */
    public function permissions(): HasMany
    {
        return $this->hasMany(AccountPermission::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'account_permissions')
            ->withPivot('access')
            ->withTimestamps();
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return HasMany<ApiTokenPermission, $this> */
    public function apiTokenPermissions(): HasMany
    {
        return $this->hasMany(ApiTokenPermission::class);
    }
}
