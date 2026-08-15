<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class WebCronKeyService
{
    private const SETTING_KEY = 'web_cron_key';

    public function __construct(private readonly AuditService $audit) {}

    public function current(): string
    {
        $setting = Setting::query()->find(self::SETTING_KEY);

        if ($setting !== null) {
            try {
                $key = Crypt::decryptString($setting->value);
                if (strlen($key) >= 43) {
                    return $key;
                }
            } catch (DecryptException) {
                // Replace invalid legacy state with a new installation-specific key.
            }
        }

        return $this->storeNewKey();
    }

    public function matches(?string $candidate): bool
    {
        return is_string($candidate)
            && strlen($candidate) >= 43
            && hash_equals($this->current(), $candidate);
    }

    public function regenerate(User $actor): string
    {
        $key = $this->storeNewKey();
        $this->audit->record('web_cron.key_regenerated', $actor);

        return $key;
    }

    private function storeNewKey(): string
    {
        $key = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        Setting::query()->updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['value' => Crypt::encryptString($key)],
        );

        return $key;
    }
}
