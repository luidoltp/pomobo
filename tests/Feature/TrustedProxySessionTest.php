<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class TrustedProxySessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_known_https_proxy_preserves_secure_session_cookie_attributes(): void
    {
        config(['session.secure' => true]);
        Route::middleware('web')->get('/_trusted-proxy-session', function (Request $request) {
            $request->session()->put('proxy-test', true);

            return response()->json([
                'secure' => $request->isSecure(),
                'root' => url('/'),
            ]);
        });

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'pomobo.example.test',
            'HTTP_X_FORWARDED_PORT' => '443',
        ])->get('/_trusted-proxy-session');

        $response->assertOk()->assertJson([
            'secure' => true,
            'root' => 'https://pomobo.example.test',
        ]);

        $sessionCookie = collect($response->headers->getCookies())
            ->first(fn (Cookie $cookie): bool => $cookie->getName() === config('session.cookie'));
        $this->assertInstanceOf(Cookie::class, $sessionCookie);
        $this->assertTrue($sessionCookie->isSecure());
        $this->assertTrue($sessionCookie->isHttpOnly());
        $this->assertSame('/', $sessionCookie->getPath());
        $this->assertSame('lax', $sessionCookie->getSameSite());
    }
}
