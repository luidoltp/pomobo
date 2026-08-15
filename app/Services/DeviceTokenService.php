<?php

namespace App\Services;

use App\Models\DeviceToken;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class DeviceTokenService
{
    public const COOKIE_NAME = 'pomobo_device';

    public function issue(User $user, ?string $userAgent = null): SymfonyCookie
    {
        $id = (string) Str::uuid();
        $plainToken = Str::random(80);
        $expiresAt = now()->addDays((int) config('pomobo.persistent_login_days', 180));

        DeviceToken::query()->create([
            'id' => $id,
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', $plainToken),
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 512),
            'expires_at' => $expiresAt,
        ]);

        return $this->cookie($id.'.'.$plainToken, $expiresAt);
    }

    public function authenticate(?string $cookieValue, ?string $userAgent = null): ?DeviceTokenAuthentication
    {
        [$id, $plainToken] = $this->parse($cookieValue);

        if ($id === null || $plainToken === null) {
            return null;
        }

        $deviceToken = DeviceToken::query()->with('user')->find($id);
        $expiresAt = $deviceToken?->getAttribute('expires_at');
        $user = $deviceToken?->user;

        if (
            $deviceToken === null
            || $deviceToken->revoked_at !== null
            || ! $expiresAt instanceof CarbonInterface
            || $expiresAt->isPast()
            || ! hash_equals($deviceToken->token_hash, hash('sha256', $plainToken))
            || ! $user instanceof User
            || ! $user->is_active
        ) {
            return null;
        }

        $rotatedToken = Str::random(80);
        $expiresAt = now()->addDays((int) config('pomobo.persistent_login_days', 180));

        $deviceToken->forceFill([
            'token_hash' => hash('sha256', $rotatedToken),
            'last_used_at' => now(),
            'expires_at' => $expiresAt,
            'user_agent' => $userAgent === null ? $deviceToken->user_agent : mb_substr($userAgent, 0, 512),
        ])->save();

        return new DeviceTokenAuthentication(
            $user,
            $this->cookie($deviceToken->getKey().'.'.$rotatedToken, $expiresAt),
        );
    }

    public function revoke(?string $cookieValue): void
    {
        [$id] = $this->parse($cookieValue);

        if ($id !== null) {
            DeviceToken::query()->whereKey($id)->update(['revoked_at' => now()]);
        }
    }

    public function revokeAll(User $user): void
    {
        $user->deviceTokens()->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public function forgetCookie(): SymfonyCookie
    {
        return Cookie::forget(self::COOKIE_NAME);
    }

    private function cookie(string $value, \DateTimeInterface $expiresAt): SymfonyCookie
    {
        return Cookie::make(
            name: self::COOKIE_NAME,
            value: $value,
            minutes: (int) max(1, now()->diffInMinutes($expiresAt)),
            path: '/',
            domain: config('session.domain'),
            secure: (bool) config('session.secure', false),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function parse(?string $cookieValue): array
    {
        if ($cookieValue === null || ! str_contains($cookieValue, '.')) {
            return [null, null];
        }

        [$id, $plainToken] = explode('.', $cookieValue, 2);

        if (! Str::isUuid($id) || strlen($plainToken) < 64) {
            return [null, null];
        }

        return [$id, $plainToken];
    }
}
