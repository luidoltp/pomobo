<?php

namespace App\Http\Controllers;

use App\Models\ColorProfile;
use App\Models\User;
use App\Services\AccountOrderService;
use App\Services\AuditService;
use App\Services\LocaleRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request, AccountOrderService $accountOrder, LocaleRegistry $locales): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return view('profile.edit', [
            'themes' => ColorProfile::query()->orderByDesc('is_system')->orderBy('name')->get(),
            'orderedAccounts' => $accountOrder->accessible($user),
            'locales' => $locales->all(),
        ]);
    }

    public function updateTheme(Request $request, AuditService $audit): RedirectResponse
    {
        $data = $request->validate([
            'color_profile_id' => ['required', 'integer', 'exists:color_profiles,id'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $oldTheme = $user->color_profile_id;
        $profile = ColorProfile::query()->findOrFail($data['color_profile_id']);
        assert($profile instanceof ColorProfile);
        $user->update(['color_profile_id' => $profile->getKey(), 'theme' => $profile->slug]);
        $audit->record('user.theme_updated', $user, $user, ['old' => $oldTheme, 'new' => $profile->getKey()]);

        return back()->with('status', __('ui.profile.design_saved'));
    }

    public function updateAccountOrder(Request $request, AccountOrderService $accountOrder): RedirectResponse
    {
        $data = $request->validate([
            'account_ids' => ['present', 'array'],
            'account_ids.*' => ['integer', 'distinct'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $accountOrder->update($user, $data['account_ids']);

        return back()->with('status', __('ui.profile.order_saved'));
    }

    public function updateLocale(Request $request, LocaleRegistry $locales, AuditService $audit): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in($locales->codes())],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $oldLocale = $user->locale;
        $user->update(['locale' => $data['locale']]);
        app()->setLocale($data['locale']);
        $audit->record('user.locale_updated', $user, $user, ['old' => $oldLocale, 'new' => $data['locale']]);

        return back()->with('status', __('ui.profile.language_saved'));
    }
}
