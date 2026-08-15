<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ColorProfile;
use App\Models\Setting;
use App\Models\User;
use App\Services\AuditService;
use App\Services\LocaleRegistry;
use App\Services\WebCronKeyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(WebCronKeyService $cronKeys, LocaleRegistry $locales): View
    {
        return view('admin.settings.edit', [
            'settings' => Setting::query()->where('key', '!=', 'web_cron_key')->pluck('value', 'key'),
            'webCronUrl' => url('/cron.php').'?key='.rawurlencode($cronKeys->current()),
            'factoryResetAvailable' => (bool) config('installation.browser_managed', false),
            'colorProfiles' => ColorProfile::query()->withCount('users')->orderByDesc('is_system')->orderBy('name')->get(),
            'locales' => $locales->all(),
        ]);
    }

    public function update(Request $request, AuditService $audit, LocaleRegistry $locales): RedirectResponse
    {
        $data = $request->validate([
            'application_name' => ['required', 'string', 'max:80'],
            'default_currency' => ['required', Rule::in(['EUR'])],
            'timezone' => ['required', 'timezone'],
            'persistent_login_days' => ['required', 'integer', 'between:1,730'],
            'transactions_per_page' => ['required', 'integer', 'between:5,100'],
            'language' => ['required', Rule::in(array_keys($locales->all()))],
        ]);
        foreach ($data as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => (string) $value]);
        }
        $audit->record('settings.updated', $request->user(), null, ['keys' => array_keys($data)]);

        return back()->with('status', __('ui.settings.saved'));
    }

    public function regenerateCronKey(Request $request, WebCronKeyService $cronKeys): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $cronKeys->regenerate($user);

        return back()->with('status', __('ui.settings.cron_regenerated'));
    }
}
