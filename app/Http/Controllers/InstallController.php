<?php

namespace App\Http\Controllers;

use App\Exceptions\InstallationException;
use App\Exceptions\InstallationLockedException;
use App\Services\InstallerService;
use App\Services\LocaleRegistry;
use App\Support\InstallationManager;
use App\Support\SystemRequirements;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use JsonException;

class InstallController extends Controller
{
    public function language(Request $request, LocaleRegistry $locales): View
    {
        $selected = $request->session()->get('installer.locale');
        if (! is_string($selected) || ! $locales->supports($selected)) {
            $selected = 'en';
            $request->session()->put('installer.locale', $selected);
        }
        app()->setLocale($selected);

        return view('install.language', [
            'locales' => $locales->all(),
            'selectedLocale' => $selected,
        ]);
    }

    public function storeLanguage(Request $request, LocaleRegistry $locales): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in($locales->codes())],
        ]);
        $request->session()->put('installer.locale', $data['locale']);
        $request->session()->forget(['installer.system', 'installer.configuration', 'installer.database']);
        app()->setLocale($data['locale']);

        return redirect()->route('install.system');
    }

    public function system(Request $request, SystemRequirements $requirements): View|RedirectResponse
    {
        if (! $request->session()->has('installer.locale')) {
            return redirect()->route('install.language');
        }

        return view('install.system', $requirements->inspect($request));
    }

    public function acceptSystem(Request $request, SystemRequirements $requirements): RedirectResponse
    {
        $this->requireLanguageStep($request);
        $result = $requirements->inspect($request);

        if ($result['has_errors']) {
            throw ValidationException::withMessages([
                'system' => __('installer.errors.requirements'),
            ]);
        }

        $request->session()->put('installer.system', true);

        return redirect()->route('install.configuration');
    }

    public function configuration(Request $request): View|RedirectResponse
    {
        if (! (bool) $request->session()->get('installer.system', false)) {
            return redirect()->route('install.system');
        }

        return view('install.configuration', [
            'configuration' => $request->session()->get('installer.configuration', [
                'app_name' => 'Pomobo',
                'timezone' => 'Europe/Vienna',
                'currency' => 'EUR',
            ]),
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    public function storeConfiguration(Request $request): RedirectResponse
    {
        $this->requireSystemStep($request);

        $configuration = $request->validate([
            'app_name' => ['required', 'string', 'max:80'],
            'timezone' => ['required', 'timezone'],
            'currency' => ['required', Rule::in(['EUR'])],
        ]);
        $configuration['locale'] = (string) $request->session()->get('installer.locale', 'en');
        $request->session()->put('installer.configuration', $configuration);

        return redirect()->route('install.database');
    }

    public function database(Request $request, InstallationManager $installation): View|RedirectResponse
    {
        if (! $request->session()->has('installer.configuration')) {
            return redirect()->route('install.configuration');
        }

        return view('install.database', [
            'sqlitePath' => $installation->sqlitePath(),
        ]);
    }

    public function storeDatabase(Request $request, InstallerService $installer): RedirectResponse
    {
        $this->requireConfigurationStep($request);

        $validated = $request->validate([
            'driver' => ['required', Rule::in(['sqlite', 'mariadb', 'mysql'])],
            'host' => ['required_unless:driver,sqlite', 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => ['required_unless:driver,sqlite', 'nullable', 'integer', 'between:1,65535'],
            'database' => ['required_unless:driver,sqlite', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_$-]+$/'],
            'username' => ['required_unless:driver,sqlite', 'nullable', 'string', 'max:128'],
            'password' => ['nullable', 'string', 'max:512'],
        ]);

        try {
            $database = $installer->testDatabase($validated);
        } catch (InstallationException $exception) {
            throw ValidationException::withMessages([
                'database_connection' => $exception->getMessage(),
            ]);
        }

        $request->session()->put(
            'installer.database',
            Crypt::encryptString(json_encode($database, JSON_THROW_ON_ERROR)),
        );

        return redirect()->route('install.administrator');
    }

    public function administrator(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('installer.database')) {
            return redirect()->route('install.database');
        }

        return view('install.administrator');
    }

    public function install(Request $request, InstallerService $installer): RedirectResponse
    {
        $this->requireDatabaseStep($request);

        $administrator = $request->validate([
            'username' => ['required', 'string', 'max:80', 'alpha_dash:ascii'],
            'display_name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        try {
            /** @var mixed $decoded */
            $decoded = json_decode(
                Crypt::decryptString((string) $request->session()->get('installer.database')),
                true,
                flags: JSON_THROW_ON_ERROR,
            );

            if (! is_array($decoded)) {
                throw new JsonException('Invalid installer database state.');
            }

            /** @var array<string, mixed> $configuration */
            $configuration = $request->session()->get('installer.configuration');
            $settings = [
                ...$configuration,
                'app_url' => rtrim($request->getSchemeAndHttpHost().$request->getBaseUrl(), '/'),
                'secure_cookies' => $request->isSecure(),
            ];

            $user = $installer->install($settings, $decoded, $administrator);
        } catch (InstallationLockedException $exception) {
            return back()->withErrors(['installation' => $exception->getMessage()])->setStatusCode(409);
        } catch (InstallationException|JsonException) {
            return back()->withErrors([
                'installation' => __('installer.errors.installation'),
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget([
            'installer.locale',
            'installer.system',
            'installer.configuration',
            'installer.database',
        ]);
        $request->session()->put('installer.complete', true);

        return redirect()->route('install.complete');
    }

    public function complete(Request $request): View
    {
        abort_unless(Auth::check() && (bool) $request->session()->get('installer.complete', false), 404);
        $request->session()->forget('installer.complete');

        return view('install.complete', [
            'cron' => '* * * * * cd '.base_path().' && /usr/bin/php artisan schedule:run >> /dev/null 2>&1',
        ]);
    }

    private function requireLanguageStep(Request $request): void
    {
        if (! $request->session()->has('installer.locale')) {
            abort(404);
        }
    }

    private function requireSystemStep(Request $request): void
    {
        $this->requireLanguageStep($request);

        if (! (bool) $request->session()->get('installer.system', false)) {
            abort(404);
        }
    }

    private function requireConfigurationStep(Request $request): void
    {
        $this->requireSystemStep($request);

        if (! $request->session()->has('installer.configuration')) {
            abort(404);
        }
    }

    private function requireDatabaseStep(Request $request): void
    {
        $this->requireConfigurationStep($request);

        if (! $request->session()->has('installer.database')) {
            abort(404);
        }
    }
}
