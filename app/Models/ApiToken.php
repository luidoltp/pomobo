<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $revoked_at
 */
class ApiToken extends Model
{
    protected $fillable = ['name', 'token_hash', 'prefix', 'created_by_user_id', 'expires_at', 'last_used_at', 'revoked_at'];

    protected $hidden = ['token_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'last_used_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }

    /** @return HasMany<ApiTokenPermission, $this> */
    public function permissions(): HasMany
    {
        return $this->hasMany(ApiTokenPermission::class);
    }

    public function canAccess(Account $account, string $required): bool
    {
        return $this->permissions()->where('account_id', $account->getKey())
            ->whereIn('access', $required === 'write' ? ['write'] : ['read', 'write'])->exists();
    }
}
