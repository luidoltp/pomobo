<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePasswordRequest;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DeviceTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ProfilePasswordController extends Controller
{
    public function edit(): View
    {
        return view('profile.password');
    }

    public function update(
        UpdatePasswordRequest $request,
        DeviceTokenService $deviceTokens,
        AuditService $audit,
    ): RedirectResponse {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $user->update(['password' => $request->validated('password')]);
        $deviceTokens->revokeAll($user);
        $audit->record('user.password_changed', $user, $user);

        return back()
            ->with('status', __('messages.password_updated'))
            ->withCookie($deviceTokens->forgetCookie());
    }
}
