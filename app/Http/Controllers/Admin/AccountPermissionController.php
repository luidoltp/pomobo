<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateAccountPermissionsRequest;
use App\Models\Account;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class AccountPermissionController extends Controller
{
    public function update(
        UpdateAccountPermissionsRequest $request,
        Account $account,
        AuditService $audit,
    ): RedirectResponse {
        $permissions = $request->validated('permissions', []);

        DB::transaction(function () use ($account, $permissions): void {
            $account->permissions()->delete();

            foreach ($permissions as $userId => $access) {
                if ($access === 'none' || ! User::query()->whereKey($userId)->where('is_active', true)->exists()) {
                    continue;
                }

                $account->permissions()->create(['user_id' => $userId, 'access' => $access]);
            }
        });

        $audit->record('account.permissions_updated', $request->user(), $account, [
            'assigned_users' => count(array_filter($permissions, fn ($access) => $access !== 'none')),
        ]);

        return back()->with('status', __('ui.accounts.permissions_updated'));
    }
}
