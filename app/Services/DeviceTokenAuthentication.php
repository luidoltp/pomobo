<?php

namespace App\Services;

use App\Models\User;
use Symfony\Component\HttpFoundation\Cookie;

final readonly class DeviceTokenAuthentication
{
    public function __construct(
        public User $user,
        public Cookie $rotatedCookie,
    ) {}
}
