<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DeviceTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('admin.users.index', [
            'users' => User::query()->orderBy('display_name')->paginate(25),
        ]);
    }

    public function create(): View
    {
        return view('admin.users.create');
    }

    public function store(StoreUserRequest $request, AuditService $audit): RedirectResponse
    {
        $data = $request->validated();
        $data['username'] = mb_strtolower($data['username']);
        $user = User::query()->create($data);
        $audit->record('user.created', $request->user(), $user, [
            'username' => $user->username,
            'is_admin' => $user->is_admin,
        ]);

        return redirect()->route('admin.users.index')->with('status', __('messages.user_created'));
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', ['managedUser' => $user]);
    }

    public function update(
        UpdateUserRequest $request,
        User $user,
        DeviceTokenService $deviceTokens,
        AuditService $audit,
    ): RedirectResponse {
        $data = $request->validated();
        $data['username'] = mb_strtolower($data['username']);
        $actor = $request->user();

        abort_unless($actor instanceof User, 403);

        if ($actor->is($user) && (! $data['is_active'] || ! $data['is_admin'])) {
            throw ValidationException::withMessages([
                'is_admin' => __('messages.cannot_demote_self'),
            ]);
        }

        $passwordChanged = filled($data['password'] ?? null);
        $wasActive = $user->is_active;
        $wasAdmin = $user->is_admin;

        if (! $passwordChanged) {
            unset($data['password']);
        }

        $user->update($data);

        if ($passwordChanged || ($wasActive && ! $user->is_active)) {
            $deviceTokens->revokeAll($user);
        }

        $audit->record('user.updated', $actor, $user, [
            'username' => $user->username,
            'active_changed' => $wasActive !== $user->is_active,
            'admin_changed' => $wasAdmin !== $user->is_admin,
            'password_changed' => $passwordChanged,
        ]);

        return redirect()->route('admin.users.index')->with('status', __('messages.user_updated'));
    }

    public function revokeDevices(
        Request $request,
        User $user,
        DeviceTokenService $deviceTokens,
        AuditService $audit,
    ): RedirectResponse {
        $deviceTokens->revokeAll($user);
        $audit->record('user.devices_revoked', $request->user(), $user);

        return back()->with('status', __('messages.devices_revoked'));
    }
}
