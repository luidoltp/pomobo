<?php

namespace App\Http\Middleware;

use App\Services\DeviceTokenService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateFromDeviceToken
{
    public function __construct(private readonly DeviceTokenService $deviceTokens) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            $cookieValue = $request->cookie(DeviceTokenService::COOKIE_NAME);

            $authentication = $this->deviceTokens->authenticate(
                is_string($cookieValue) ? $cookieValue : null,
                $request->userAgent(),
            );

            if ($authentication !== null) {
                Auth::login($authentication->user);
                $request->session()->migrate(true);
                Cookie::queue($authentication->rotatedCookie);
            }
        }

        return $next($request);
    }
}
