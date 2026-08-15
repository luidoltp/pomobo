<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DeviceTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(
        LoginRequest $request,
        AuditService $audit,
        DeviceTokenService $deviceTokens,
    ): RedirectResponse {
        $validated = $request->validated();
        $username = mb_strtolower($validated['username']);
        $user = User::query()->where('username', $username)->first();

        if ($user === null || ! $user->is_active || ! Hash::check($validated['password'], $user->password)) {
            $audit->record('auth.login_failed', $user, $user, ['username' => $username]);

            throw ValidationException::withMessages([
                'username' => __('auth.failed'),
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        $audit->record('auth.login_succeeded', $user, $user);

        $response = redirect()->intended(route('dashboard'));

        if ($request->boolean('remember')) {
            $response->withCookie($deviceTokens->issue($user, $request->userAgent()));
        }

        return $response;
    }

    public function destroy(
        Request $request,
        AuditService $audit,
        DeviceTokenService $deviceTokens,
    ): RedirectResponse {
        $user = $request->user();

        if ($user !== null) {
            $audit->record('auth.logout', $user, $user);
        }

        $cookieValue = $request->cookie(DeviceTokenService::COOKIE_NAME);
        $deviceTokens->revoke(is_string($cookieValue) ? $cookieValue : null);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withCookie($deviceTokens->forgetCookie());
    }
}
