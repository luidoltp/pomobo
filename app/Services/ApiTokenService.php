<?php

namespace App\Services;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Support\Str;

class ApiTokenService
{
    /**
     * @param  array<int, string>  $permissions
     * @return array{0: ApiToken, 1: string}
     */
    public function issue(string $name, User $creator, array $permissions, ?\DateTimeInterface $expiresAt = null): array
    {
        $plain = Str::random(64);
        $prefix = 'pmb_'.Str::lower(Str::random(8));
        $token = ApiToken::query()->create([
            'name' => $name, 'token_hash' => hash('sha256', $plain), 'prefix' => $prefix,
            'created_by_user_id' => $creator->getKey(), 'expires_at' => $expiresAt,
        ]);
        foreach ($permissions as $accountId => $access) {
            if (in_array($access, ['read', 'write'], true)) {
                $token->permissions()->create(['account_id' => $accountId, 'access' => $access]);
            }
        }

        return [$token, $prefix.'.'.$plain];
    }

    public function authenticate(?string $bearer): ?ApiToken
    {
        if ($bearer === null || ! str_contains($bearer, '.')) {
            return null;
        }
        [, $plain] = explode('.', $bearer, 2);
        $token = ApiToken::query()->with('permissions')->where('token_hash', hash('sha256', $plain))->first();
        if ($token === null || $token->revoked_at !== null || ($token->expires_at !== null && $token->expires_at->isPast())) {
            return null;
        }
        $token->forceFill(['last_used_at' => now()])->save();

        return $token;
    }
}
