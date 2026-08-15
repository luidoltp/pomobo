<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\InstallationResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class InstallationResetController extends Controller
{
    public function transactions(Request $request, InstallationResetService $reset): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'confirmation' => ['required', Rule::in([__('ui.settings.reset_transactions_phrase')])],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $reset->deleteTransactions($user);

        return back()->with('status', __('ui.settings.reset_transactions_done'));
    }

    public function factory(Request $request, InstallationResetService $reset): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'confirmation' => ['required', Rule::in([__('ui.settings.factory_phrase')])],
        ]);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $reset->factoryReset();

        return redirect()->route('install.language');
    }
}
